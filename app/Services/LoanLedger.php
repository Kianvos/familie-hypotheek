<?php

namespace App\Services;

use App\Models\Entry;
use App\Models\Loan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class LoanLedger
{
    public function __construct(private Timeline $timeline, private MonthlyOverview $months) {}

    /** Use one lock per loan for registration, automatic catch-up and changes to the schedule. */
    public function withLoan(User $user, int $id, callable $action): mixed
    {
        return DB::transaction(function () use ($user, $id, $action) {
            $loan = Loan::visibleTo($user)->lockForUpdate()->findOrFail($id);
            $loan->load(['participants', 'entries']);
            $this->sync($loan);

            return $action($loan);
        }, 3);
    }

    /** Idempotent on wake-up, including when both partners open the dashboard. */
    public function sync(Loan $loan): void
    {
        if (! $loan->automatic) {
            return;
        }
        $today = today()->toDateString();
        $inserts = [];
        $remaining = $this->balance($loan);
        foreach ($this->timeline->schedule($loan) as $row) {
            if ($row['date'] > $today) {
                break;
            }
            if ($row['paid'] || ! $row['amount'] || $row['date'] < $loan->auto_from || in_array($row['period'], $loan->skipped ?? [])) {
                continue;
            }
            $principal = min($row['amount'] - $row['interest'], $remaining);
            $remaining -= $principal;
            $inserts[] = [
                'loan_id' => $loan->id, 'kind' => 'payment', 'date' => $row['date'], 'period' => $row['period'],
                'amount' => $principal + $row['interest'], 'interest' => $row['interest'],
                'depot_credit' => $row['calculated_credit'],
                'gift_mode' => $loan->gift_mode, 'automatic' => true, 'confirmed' => false,
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        if ($inserts) {
            foreach (array_chunk($inserts, 60) as $chunk) {
                Entry::insert($chunk);
            }
            $loan->load('entries');
        }
    }

    public function balance(Loan $loan): int
    {
        return $loan->openingDebt() + ($loan->fullDebt() ? 0 : $loan->entries->where('kind', 'draw')->sum('amount'))
            - $loan->entries->sum(fn (Entry $entry) => $entry->repayment());
    }

    /**
     * Month-end balances follow the dashboard, including registrations awaiting review.
     *
     * @return list<array{period: string, balance: int, extra: int, draw: int}>
     */
    private function balanceHistory(Loan $loan): array
    {
        $entries = $loan->entries->groupBy(fn (Entry $entry): string => substr($entry->date, 0, 7));
        $balance = $loan->openingDebt();
        $history = [];
        $today = today();
        for ($date = CarbonImmutable::parse($loan->start)->startOfMonth(); $date <= $today; $date = $date->addMonth()) {
            $period = $date->format('Y-m');
            $extra = $draw = 0;
            foreach ($entries[$period] ?? [] as $entry) {
                if ($entry->kind === 'extra') {
                    $extra += $entry->amount;
                } elseif ($entry->kind === 'draw') {
                    $draw += $entry->amount;
                }
                $balance -= $entry->repayment();
            }
            if (! $loan->fullDebt()) {
                $balance += $draw;
            }
            $history[] = ['period' => $period, 'balance' => $balance, 'extra' => $extra, 'draw' => $draw];
        }

        return $history;
    }

    public function rescheduleFirstPayment(Loan $loan): void
    {
        $confirmed = $loan->entries->where('confirmed', true);
        if ($loan->combinesFirstPayment()) {
            abort_if($confirmed->contains('period', substr($loan->start, 0, 7)), 422, 'Je kunt de startmaand niet samenvoegen zolang er een bevestigde betaling voor die maand staat.');
        } else {
            $last = $loan->lastPeriod();
            $outside = $confirmed->contains(fn (Entry $entry): bool => $entry->period > $last
                || ($entry->kind === 'draw' && substr($entry->date, 0, 7) > $last));
            abort_if($outside, 422, 'Door deze wijziging valt een bevestigde betaling of depotopname buiten de looptijd.');
        }

        $this->refreshHistory($loan, reprice: true, reschedule: true);
        $this->sync($loan);
    }

    /** Reprice only unverified estimates. Never overwrite amounts checked against a statement. */
    public function refreshHistory(Loan $loan, bool $reprice = false, bool $reschedule = false): void
    {
        $loan->load('entries');
        $pending = $loan->entries->where('confirmed', false)->where('automatic', true);
        if ($reprice && $pending->isNotEmpty()) {
            $model = clone $loan;
            $model->setRelation('entries', $loan->entries->where('confirmed', true));
            $estimate = collect($this->timeline->schedule($model))->keyBy('period');
            $today = today()->toDateString();
            foreach ($pending as $item) {
                $row = $estimate->get($item->period);
                if (! $row || ! $row['amount'] || ($reschedule && $row['date'] > $today)) {
                    $item->delete();
                } else {
                    $item->update(['amount' => $row['amount'], 'interest' => $row['interest'],
                        'date' => $reschedule ? $row['date'] : $item->date, 'depot_credit' => $row['calculated_credit']]);
                }
            }
            $loan->load('entries');
        }
        $balance = $loan->openingDebt();
        foreach ($loan->entries->reverse() as $item) {
            $balance += $item->kind === 'draw' && ! $loan->fullDebt() ? $item->amount : -$item->repayment();
            abort_if($balance < 0, 422, 'Door deze wijziging zou de schuld op een eerdere datum negatief worden.');
        }
    }

    public function snapshot(Loan $loan, User $user): array
    {
        $agreed = $loan->entries->sum(fn (Entry $entry) => $entry->agreedGift());
        $given = $loan->entries->where('kind', 'gift')->sum('amount');
        $used = $loan->entries->where('kind', 'draw')->sum('amount');
        $schedule = $this->timeline->schedule($loan);
        $held = $this->timeline->heldCredit($schedule, today()->toDateString());
        $available = $loan->depotTotal() - $used;
        $role = $loan->participants->whereIn('user_id', $user->household())->first()->role;
        $members = $loan->participants->map(fn ($participant) => [
            'id' => $participant->id, 'role' => $participant->role, 'name' => $participant->name,
            'linked' => (bool) $participant->user_id, 'self' => $participant->user_id === $user->id,
            'primary' => $loan->participants->firstWhere('role', $participant->role)->id === $participant->id,
            'invited' => $participant->expires_at?->isFuture() ?? false,
            'owner' => $participant->user_id === $loan->owner_id,
        ]);

        return [
            ...$loan->only(['id', 'kind', 'name', 'address', 'purpose', 'reference', 'principal', 'initial_draw', 'rate', 'months', 'method', 'start', 'day', 'arrears', 'automatic', 'gift_mode', 'share', 'terms']),
            'combine_first_payment' => $loan->combinesFirstPayment(),
            'owner' => $user->id === $loan->owner_id, 'role' => $role,
            'participants' => $members, 'balance' => $this->balance($loan),
            'balance_history' => $loan->start <= today()->toDateString() ? $this->balanceHistory($loan) : [],
            'drawn' => $loan->openingDebt() + ($loan->fullDebt() ? 0 : $used),
            'depot_total' => $loan->depotTotal(), 'depot_used' => $used, 'depot_remaining' => $available + $held,
            'depot_available' => $available, 'depot_held' => $held, 'depot_settlement' => $loan->depot_settlement,
            'depot_mode' => $loan->depot_mode, 'depot_rate' => $loan->depot_rate,
            'agreed' => $agreed, 'given' => $given,
            'entries' => $loan->entries->map(fn (Entry $entry) => [
                'can_delete' => $user->id === $loan->owner_id || $user->id === $entry->created_by,
                'net_amount' => $entry->netAmount(),
                ...$entry->only(['id', 'kind', 'amount', 'interest', 'depot_credit', 'date', 'period', 'gift_period', 'confirmed', 'automatic', 'gift_mode', 'note']),
            ]),
            'schedule' => $this->months->annotate($loan, $schedule),
        ];
    }

    /** Cash totals by actual payment date. Generated rows need to be verified against bank statements. */
    public function report(Loan $loan, int $year): array
    {
        $from = "$year-01-01";
        $until = min("$year-12-31", today()->toDateString());
        $verified = $loan->entries->where('confirmed', true)->whereIn('kind', ['payment', 'extra', 'draw']);
        $rows = $verified->whereBetween('date', [$from, $until])->reverse()->sortBy('date');
        $balanceAt = function (string $cutoff) use ($loan, $verified): int {
            if ($loan->start > $cutoff) {
                return 0;
            }
            $past = $verified->where('date', '<=', $cutoff);

            return $loan->openingDebt() + ($loan->fullDebt() ? 0 : $past->where('kind', 'draw')->sum('amount')) - $past->sum(fn (Entry $entry) => $entry->repayment());
        };

        return [
            'year' => $year, 'until' => $until, 'rows' => $rows,
            'opening' => $balanceAt(($year - 1).'-12-31'), 'closing' => $balanceAt($until),
            'paidInterest' => $rows->sum('interest'), 'repaid' => $rows->sum(fn (Entry $entry) => $entry->repayment()),
            'depotOpening' => $loan->start > $until ? 0 : $loan->depotTotal() - $verified->where('kind', 'draw')->where('date', '<', $from)->sum('amount'),
            'heldCredit' => $loan->deferredCredit() ? $this->timeline->heldCredit($this->timeline->schedule($loan), $until) : 0,
            'depotCredit' => $rows->sum('depot_credit'),
            'netInstalments' => $rows->where('kind', 'payment')->sum(fn (Entry $entry) => $entry->netAmount()),
            'draws' => ($loan->fullDebt() ? 0 : $rows->where('kind', 'draw')->sum('amount')) + ($loan->start >= $from && $loan->start <= $until ? $loan->openingDebt() : 0),
            'pending' => $loan->entries->where('confirmed', false)->where('date', '<=', $until)->count(),
        ];
    }
}
