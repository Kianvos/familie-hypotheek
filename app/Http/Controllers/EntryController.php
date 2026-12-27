<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Services\LoanLedger;
use App\Services\Timeline;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class EntryController extends Controller
{
    public function amend(Request $request, int $loan, int $id, LoanLedger $ledger, Timeline $timeline): array
    {
        return $this->store($request, $loan, $ledger, $timeline, $id);
    }

    public function store(Request $request, int $loan, LoanLedger $ledger, Timeline $timeline, ?int $amendId = null): array
    {
        $data = $request->validate([
            'kind' => 'required|in:payment,extra,gift,draw', 'date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'period' => 'required_if:kind,payment|nullable|date_format:Y-m', 'amount' => 'required|integer|between:1,10000000000',
            'gift_period' => 'exclude_unless:kind,gift|nullable|date_format:Y-m',
            'interest' => 'required_if:kind,payment|nullable|integer|between:0,10000000000|lte:amount',
            'depot_credit' => 'exclude_unless:kind,payment|integer|between:0,10000000000',
            'note' => 'nullable|string|max:250',
        ], ['date.before_or_equal' => 'De betaaldatum ligt nog in de toekomst.', 'interest.lte' => 'De rente kan niet hoger zijn dan de betaling.']);

        return $ledger->withLoan($request->user(), $loan, function (Loan $loan) use ($data, $request, $ledger, $timeline, $amendId) {
            abort_if($data['date'] < $loan->start, 422, 'De gekozen datum ligt vóór de start van de lening.');
            $kind = $data['kind'];
            $previous = $amendId ? $loan->entries->find($amendId) : null;
            if ($amendId !== null) {
                abort_unless($previous && $previous->kind === $kind && in_array($kind, ['draw', 'payment']), 404);
                abort_unless(! $previous->confirmed || $previous->created_by === $request->user()->id || $loan->owner_id === $request->user()->id, 403);
                abort_if($kind === 'payment' && $data['period'] !== $previous->period, 422, 'Je kunt de termijn niet wijzigen.');
            }
            if ($kind === 'payment') {
                abort_if(! $loan->fullDebt() && ($data['depot_credit'] ?? 0), 422, 'Dit leningdeel heeft geen depotvergoeding.');
                $row = collect($timeline->schedule($loan))->firstWhere('period', $data['period']);
                abort_unless($row && ($previous || ! $row['paid']), 422, 'Deze termijn is al geregistreerd of valt buiten de looptijd.');
                abort_if($data['period'] > substr($data['date'], 0, 7), 422, 'De betaalmaand ligt vóór de termijn.');
            } else {
                $data['interest'] = 0;
                $data['period'] = null;
            }
            if ($kind === 'gift') {
                abort_if($loan->kind === 'bank', 422, 'Voor het bankdeel kun je geen schenking boeken.');
                $this->checkGiftPeriod($loan, $data['gift_period'] ?? null, $timeline);
            } elseif ($kind === 'draw') {
                $changes = $loan->changes ?? [];
                $end = $changes ? max(array_keys($changes)) : substr($loan->start, 0, 7);
                $length = $changes[$end]['months'] ?? $loan->months;
                abort_if($data['date'] >= CarbonImmutable::parse($end.'-01')->addMonths($length)->toDateString(), 422, 'Deze opname valt na de looptijd.');
                abort_if($loan->entries->where('kind', 'draw')->sum('amount') + $data['amount'] - ($previous?->amount ?? 0) > $loan->depotTotal(), 422, 'Deze opname is hoger dan het resterende bouwdepot.');
            } else {
                abort_if($ledger->balance($loan) + ($previous?->repayment() ?? 0) < $data['amount'] - $data['interest'], 422, 'Je kunt niet meer aflossen dan de restschuld.');
                $data['gift_mode'] = $previous?->gift_mode ?? $loan->gift_mode;
            }
            $entry = $previous ?? $loan->entries()->make();
            $entry->fill([...$data, 'created_by' => $request->user()->id, 'confirmed' => true])->save();
            if ($kind !== 'gift') {
                $ledger->refreshHistory($loan, $loan->depotTotal() > 0);
            }

            return ['id' => $entry->id];
        });
    }

    public function assignGift(Request $request, int $loan, int $id, LoanLedger $ledger, Timeline $timeline): array
    {
        $period = $request->validate(['gift_period' => 'present|nullable|date_format:Y-m'])['gift_period'];

        return $ledger->withLoan($request->user(), $loan, function (Loan $loan) use ($id, $request, $period, $timeline) {
            $entry = $loan->entries->find($id);
            abort_unless($loan->kind === 'family' && $entry?->kind === 'gift', 404);
            abort_unless($request->user()->id === $loan->owner_id || $entry->created_by === $request->user()->id, 403);
            $this->checkGiftPeriod($loan, $period, $timeline);
            $entry->update(['gift_period' => $period]);

            return [];
        });
    }

    private function checkGiftPeriod(Loan $loan, ?string $period, Timeline $timeline): void
    {
        if ($period !== null) {
            $row = collect($timeline->schedule($loan))->firstWhere('period', $period);
            abort_unless($row && $row['amount'] > 0, 422, 'Deze maand heeft geen betaaltermijn voor deze hypotheek.');
        }
    }

    public function confirm(Request $request, int $loan, LoanLedger $ledger): array
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:720', 'ids.*' => 'required|integer']);

        return $ledger->withLoan($request->user(), $loan, function (Loan $loan) use ($data, $request) {
            $loan->entries()->whereIn('id', $data['ids'])->where('confirmed', false)
                ->update(['confirmed' => true, 'created_by' => $request->user()->id]);

            return [];
        });
    }

    public function destroy(Request $request, int $loan, int $id, LoanLedger $ledger): array
    {
        return $ledger->withLoan($request->user(), $loan, function (Loan $loan) use ($id, $request, $ledger) {
            $entry = $loan->entries->find($id);
            abort_unless($entry, 404);
            abort_unless($request->user()->id === $loan->owner_id || $entry->created_by === $request->user()->id, 403);
            if ($entry->period) {
                $loan->update(['skipped' => array_unique([...($loan->skipped ?? []), $entry->period])]);
            }
            $entry->delete();
            if ($entry->kind !== 'gift') {
                $ledger->refreshHistory($loan, $loan->depotTotal() > 0);
            }

            return [];
        });
    }
}
