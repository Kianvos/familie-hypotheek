<?php

namespace App\Services;

use App\Models\Entry;
use App\Models\Loan;

class MonthlyOverview
{
    /** Derive the overview without editing the original amounts, dates or tax records. */
    public function annotate(Loan $loan, array $schedule): array
    {
        $today = today()->toDateString();
        $payments = $loan->entries->where('kind', 'payment')->keyBy('period');
        $extra = $loan->entries->where('kind', 'extra')
            ->groupBy(fn (Entry $entry) => substr($entry->date, 0, 7))
            ->map(fn ($entries) => $entries->sum(fn (Entry $entry) => $entry->agreedGift()));

        $rows = [];
        foreach ($schedule as $term) {
            $key = $term['period'];
            $payment = $payments->get($key);
            $target = $payment?->agreedGift() ?? Entry::giftFor(
                $loan->gift_mode, $term['interest'], $term['amount'] - $term['interest']
            );
            $rows[$key] = [
                ...$term,
                'payment_id' => $payment?->id,
                'payment_status' => match (true) {
                    $payment?->confirmed => 'paid',
                    $payment !== null => 'review',
                    ! $term['amount'] => 'none',
                    $term['date'] > $today => 'scheduled',
                    default => 'open',
                },
                'gift_target' => $target + ($extra[$key] ?? 0),
                'extra_target' => $extra[$key] ?? 0,
                'gifted' => 0,
                'gifts' => [],
            ];
        }

        if ($loan->kind === 'family') {
            $this->allocateGifts($loan, $rows, substr($today, 0, 7));
        }

        return array_values($rows);
    }

    /**
     * Explicit assignments take priority. Split untargeted gifts in cents, first across
     * registered terms, then unpaid months through the current month, oldest first.
     */
    private function allocateGifts(Loan $loan, array &$rows, string $month): void
    {
        $pool = [];
        foreach ($loan->entries->reverse() as $gift) {
            if ($gift->kind !== 'gift') {
                continue;
            }
            if ($gift->gift_period === null) {
                $pool[] = ['id' => $gift->id, 'left' => $gift->amount];
            } elseif (isset($rows[$gift->gift_period])) {
                $this->credit($rows[$gift->gift_period], $gift->id, $gift->amount);
            }
        }

        $cursor = 0;
        foreach ([true, false] as $registered) {
            foreach ($rows as $period => $row) {
                if (! isset($pool[$cursor])) {
                    return;
                }
                if ($row['paid'] !== $registered || $period > $month) {
                    continue;
                }
                $needed = $row['gift_target'] - $row['gifted'];
                while ($needed > 0 && isset($pool[$cursor])) {
                    $amount = min($needed, $pool[$cursor]['left']);
                    $this->credit($rows[$period], $pool[$cursor]['id'], $amount);
                    $needed -= $amount;
                    $pool[$cursor]['left'] -= $amount;
                    if ($pool[$cursor]['left'] === 0) {
                        $cursor++;
                    }
                }
            }
        }
    }

    private function credit(array &$row, int $giftId, int $amount): void
    {
        $row['gifted'] += $amount;
        $row['gifts'][] = ['id' => $giftId, 'amount' => $amount];
    }
}
