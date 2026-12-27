<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Services\LoanLedger;
use App\Services\Timeline;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class LoanController extends Controller
{
    private function details(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:90', 'purpose' => 'required|string|max:120',
            'address' => 'nullable|string|max:180', 'reference' => 'nullable|string|max:60',
            'terms' => 'nullable|string|max:2000', 'share' => 'required|integer|between:0,100',
            'day' => 'required|integer|between:1,31', 'arrears' => 'required|boolean',
            'combine_first_payment' => 'sometimes|boolean',
            'automatic' => 'required|boolean', 'gift_mode' => 'required|in:none,interest,principal,both',
        ]);
    }

    public function store(Request $request): array
    {
        $base = $this->details($request);
        $data = $request->validate([
            'kind' => 'required|in:family,bank', 'role' => 'required|in:borrower,lender',
            'principal' => 'required|integer|between:100,10000000000',
            'initial_draw' => 'required|integer|between:0,10000000000|lte:principal',
            'depot_settlement' => 'sometimes|in:direct,next',
            'depot_mode' => 'sometimes|in:full,drawn', 'depot_rate' => 'sometimes|integer|between:0,3000',
            'method' => 'required|in:linear,annuity,interest',
            'months' => 'required|integer|between:1,600', 'rate' => 'required|integer|between:0,3000',
            'start' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before:2200-01-01',
            'borrowers' => 'required|array|list|min:1|max:2', 'borrowers.*' => 'required|string|max:100',
            'lenders' => 'required|array|list|min:1|max:2', 'lenders.*' => 'required|string|max:100',
        ]);
        if ($data['initial_draw'] == $data['principal'] || ($data['depot_mode'] ?? 'drawn') === 'drawn') {
            $data['depot_mode'] = 'drawn';
            $data['depot_rate'] = 0;
            $data['depot_settlement'] = 'direct';
        }
        if ($data['kind'] === 'bank') {
            abort_if($data['role'] !== 'borrower' || count($data['lenders']) !== 1, 422, 'Een bankhypotheek is alleen voor leningnemers.');
            $base['gift_mode'] = 'none';
        }

        return DB::transaction(function () use ($data, $base, $request) {
            $loan = Loan::create([
                ...$base, ...Arr::except($data, ['borrowers', 'lenders', 'role']),
                'owner_id' => $request->user()->id, 'auto_from' => $data['start'],
            ]);
            foreach (['borrower', 'lender'] as $role) {
                foreach ($data[$role.'s'] as $i => $name) {
                    $loan->participants()->create(['name' => $name, 'role' => $role,
                        'user_id' => $role === $data['role'] && $i === 0 ? $request->user()->id : null]);
                }
            }

            return ['id' => $loan->id];
        });
    }

    public function update(Request $request, int $loan, LoanLedger $ledger): array
    {
        $base = $this->details($request);
        $data = $request->validate([
            'catch_up' => 'sometimes|boolean', 'retroactive' => 'sometimes|boolean',
            'borrowers' => 'required|array|list|min:1|max:2', 'borrowers.*' => 'required|string|max:100',
            'lenders' => 'required|array|list|min:1|max:2', 'lenders.*' => 'required|string|max:100',
        ]);

        return $ledger->withLoan($request->user(), $loan, function (Loan $loan) use ($request, $base, $data, $ledger) {
            abort_unless($loan->owner_id === $request->user()->id, 403);
            if ($loan->kind === 'bank') {
                abort_if(count($data['lenders']) !== 1, 422);
                $base['gift_mode'] = 'none';
            }
            foreach (['borrower', 'lender'] as $role) {
                $people = $loan->participants->where('role', $role)->values();
                foreach ($people as $i => $person) {
                    $name = $data[$role.'s'][$i] ?? null;
                    if ($name === $person->name) {
                        continue;
                    }
                    abort_if($person->user_id && $person->user_id !== $loan->owner_id, 422, 'Trek eerst de toegang van deze deelnemer in.');
                    if ($name) {
                        $person->update(['name' => $name, 'invitation' => null, 'expires_at' => null]);
                    } else {
                        abort_if((bool) $person->user_id, 422);
                        $person->delete();
                    }
                }
                if (count($data[$role.'s']) > count($people)) {
                    $loan->participants()->create(['name' => $data[$role.'s'][1], 'role' => $role]);
                }
            }
            if ($base['automatic'] && (! $loan->automatic || $request->boolean('catch_up'))) {
                $base['auto_from'] = $request->boolean('catch_up') ? $loan->start : today()->toDateString();
            }
            $loan->update($base);
            if ($loan->wasChanged('combine_first_payment')) {
                $ledger->rescheduleFirstPayment($loan);
            }
            if ($request->boolean('retroactive')) {
                $loan->entries()->whereIn('kind', ['payment', 'extra'])->update(['gift_mode' => $loan->gift_mode]);
            }

            return [];
        });
    }

    public function depot(Request $request, int $loan, LoanLedger $ledger): array
    {
        $data = $request->validate([
            'total' => 'required|integer|between:0,10000000000',
            'depot_settlement' => 'sometimes|in:direct,next',
            'depot_mode' => 'required|in:full,drawn',
            'depot_rate' => 'required|integer|between:0,3000',
        ]);

        return $ledger->withLoan($request->user(), $loan, function (Loan $loan) use ($request, $data, $ledger) {
            abort_unless($loan->owner_id === $request->user()->id, 403);
            abort_if($data['total'] > $loan->principal || $data['total'] < $loan->entries->where('kind', 'draw')->sum('amount'), 422, 'Het depotbedrag moet tussen de opnames en de hoofdsom liggen.');
            $full = $data['total'] && $data['depot_mode'] === 'full';
            abort_if(! $full && $loan->entries->where('confirmed', true)->sum('depot_credit') > 0, 422, 'Dit leningdeel heeft al bevestigde rentevergoedingen.');
            $loan->update(['initial_draw' => $loan->principal - $data['total'], 'depot_mode' => $full ? 'full' : 'drawn',
                'depot_rate' => $full ? $data['depot_rate'] : 0,
                'depot_settlement' => $full ? ($data['depot_settlement'] ?? $loan->depot_settlement) : 'direct']);
            $ledger->refreshHistory($loan, true);

            return [];
        });
    }

    public function change(Request $request, int $loan, LoanLedger $ledger, Timeline $timeline): array
    {
        $data = $request->validate(['months' => 'required|integer|between:1,600', 'rate' => 'required|integer|between:0,3000',
            'pause' => 'required|integer|min:0|lt:months', 'apply' => 'required|boolean']);

        return $ledger->withLoan($request->user(), $loan, function (Loan $loan) use ($data, $request, $timeline) {
            $rows = collect($timeline->schedule($loan));
            $next = $rows->first(fn ($row) => ! $row['paid'] && $row['amount'] > 0);
            abort_unless($next && $next['date'] > today()->toDateString(), 422, 'Werk eerst de openstaande termijnen bij. Er moet een toekomstige termijn zijn.');
            abort_if($rows->contains(fn ($row) => $row['paid'] && $row['period'] > $next['period']), 422, 'Controleer eerst de vooruitbetaalde termijnen.');
            $changes = $loan->changes ?? [];
            $changes[$next['period']] = Arr::except($data, ['apply']);
            $loan->changes = $changes;
            $forecast = collect($timeline->schedule($loan))->where('period', '>=', $next['period']);
            if ($data['apply']) {
                abort_unless($loan->owner_id === $request->user()->id, 403);
                $loan->save();
            }

            return ['next' => $forecast->first(), 'after' => $forecast->firstWhere('paused', false),
                'end' => $forecast->last()['date'], 'interest' => $forecast->sum('interest')];
        });
    }

    public function destroy(Request $request, int $loan, LoanLedger $ledger): array
    {
        return $ledger->withLoan($request->user(), $loan, function (Loan $loan) use ($request) {
            abort_unless($loan->owner_id === $request->user()->id, 403);
            abort_if($loan->participants->whereNotNull('user_id')->count() > 1, 422, 'Trek eerst de gedeelde toegang in.');
            $loan->delete();

            return [];
        });
    }
}
