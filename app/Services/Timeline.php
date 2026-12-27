<?php

namespace App\Services;

use App\Models\Loan;
use Carbon\CarbonImmutable;

class Timeline
{
    /** Amounts are cents, rates are basis points per year. Posted periods keep their actual split. */
    public function schedule(Loan $loan): array
    {
        $period = CarbonImmutable::parse($loan->start)->startOfMonth();
        $balance = $loan->openingDebt();
        $depot = $loan->depotTotal();
        $full = $loan->fullDebt();
        $deferred = $loan->deferredCredit();
        $combined = $loan->combinesFirstPayment();
        $carriedInterest = $carriedCredit = 0;
        $unsettled = [];
        $previousCredit = 0;
        $payments = $loan->entries->where('kind', 'payment')->keyBy('period');
        $movements = $loan->entries->whereIn('kind', ['draw', 'extra'])->sortBy('date')->values();
        $cursor = 0;
        $rate = $loan->rate;
        $end = $loan->scheduleMonthsFrom($period->format('Y-m'));
        $pause = 0;
        $recalculate = true;
        $rows = [];
        for ($i = 0; $i < $end; $i++, $period = $period->addMonth()) {
            $key = $period->format('Y-m');
            $partial = $combined && $i === 0;
            $bill = $loan->arrears ? $period->addMonth() : $period;
            $due = max($loan->start, $bill->day(min($loan->day, $bill->daysInMonth))->toDateString());
            $change = $loan->changes[$key] ?? null;
            if ($change) {
                $rate = $change['rate'];
                $end = $i + $loan->scheduleMonthsFrom($key);
                $pause = $change['pause'];
                $recalculate = true;
            }

            if ($balance === 0 && ! $carriedInterest && ! isset($movements[$cursor]) && ! $payments->has($key) && ! $depot) {
                break;
            }
            // Combined payments use actual days / 360 for the opening period and
            // 30 / 360 thereafter. Booking and settlement dates stay on the calendar.
            $days = $combined ? 30 : $period->daysInMonth;
            $lastDay = $partial ? $period->daysInMonth : $days;
            $activeDays = $i === 0 && ($partial || $loan->depotTotal()) ? $lastDay + 1 - (int) substr($loan->start, 8) : $days;
            $debtDays = $balance * $activeDays;
            $depotDays = $depot * $activeDays;
            $monthEnd = $period->endOfMonth()->toDateString();
            $earned = 0;
            if ($deferred) {
                // Round the opening interest and each deduction separately. A credit stays
                // interest-bearing through the settlement day, including month-end.
                $earned = $this->depotInterest($depot + array_sum($unsettled), $activeDays, $days, $loan->depot_rate);
                foreach ($unsettled as $date => $amount) {
                    if ($date <= $monthEnd) {
                        $daysAfter = $date === $monthEnd ? 0 : max(0, $days - (int) substr($date, 8));
                        $earned -= $this->depotInterest($amount, $daysAfter, $days, $loan->depot_rate);
                        unset($unsettled[$date]);
                    }
                }
            }
            $movementTotal = 0;
            while (isset($movements[$cursor]) && substr($movements[$cursor]->date, 0, 7) === $key) {
                $movement = $movements[$cursor++];
                $remainingDays = $lastDay + 1 - min($lastDay, (int) substr($movement->date, 8));
                $delta = -$movement->amount;
                if ($movement->kind === 'draw') {
                    $depot -= $movement->amount;
                    $depotDays -= $movement->amount * $remainingDays;
                    if ($deferred) {
                        $earned -= $this->depotInterest($movement->amount, $remainingDays, $days, $loan->depot_rate);
                    }
                    $delta = $full ? 0 : $movement->amount;
                }
                $movementTotal += $delta;
                if ($loan->depotTotal()) {
                    $debtDays += $delta * $remainingDays;
                }
            }
            $left = $end - $i;
            $monthlyRate = $rate / 120000;
            $interest = (int) round(max(0, $debtDays) * $rate / (120000 * $days));
            $settlesOn = null;
            if ($deferred) {
                $earned = max(0, $earned);
                $followingMonth = $period->addMonths($partial ? 2 : 1);
                $settlingPeriod = $loan->arrears ? $followingMonth->subMonth() : $followingMonth;
                $settlement = $payments->get($settlingPeriod->format('Y-m'));
                $settlesOn = $settlement?->date ?? $followingMonth->day(min($loan->day, $followingMonth->daysInMonth))->toDateString();
                $credit = $earned;
                if ($settlement?->confirmed) {
                    // A single confirmed credit can cover both opening months.
                    $earned = $partial ? min($earned, $settlement->depot_credit) : max(0, $settlement->depot_credit - $carriedCredit);
                }
                if ($settlesOn > $monthEnd && $earned) {
                    $unsettled[$settlesOn] = ($unsettled[$settlesOn] ?? 0) + $earned;
                }
            } else {
                $credit = $full ? (int) round(max(0, $depotDays) * $loan->depot_rate / (120000 * $days)) : 0;
            }
            if ($partial) {
                $carriedInterest = $interest;
                $carriedCredit = $credit;
                $interest = $credit = 0;
            } else {
                $interest += $carriedInterest;
                $credit += $carriedCredit;
                $carriedInterest = $carriedCredit = 0;
            }
            $calculated = $interest;
            if ($deferred && ! $loan->arrears) {
                [$credit, $previousCredit] = [$previousCredit, $credit];
            }
            if ($recalculate && ! $partial) {
                $fixed = (int) round($balance / $left);
                $annuity = $rate === 0 ? $fixed :
                    (int) round($balance * $monthlyRate / (1 - (1 + $monthlyRate) ** (-$left)));
                $recalculate = false;
            }
            $principal = match (true) {
                $partial => 0,
                $left === 1 => $balance,
                $pause > 0, $loan->method === 'interest' => 0,
                $loan->method === 'linear' => $fixed,
                default => max(0, $annuity - (int) round($balance * $monthlyRate))
            };
            $closingBeforePayment = max(0, $balance + $movementTotal);
            $principal = $left === 1 ? $closingBeforePayment : min($closingBeforePayment, $principal);
            $posted = $payments->get($key);
            if ($posted) {
                $recalculate = $posted->repayment() !== $principal;
                $principal = $posted->repayment();
                $interest = $posted->interest;
            }
            $balance = max(0, $closingBeforePayment - $principal);
            $recalculate = $recalculate || $movementTotal !== 0;
            $rows[] = [
                'period' => $key, 'date' => $due, 'amount' => $principal + $interest,
                'depot_credit' => $posted?->depot_credit ?? $credit,
                'net_amount' => $posted?->netAmount() ?? ($principal + $interest - $credit),
                'interest' => $interest, 'balance' => $balance, 'rate' => $rate, 'paid' => $posted !== null,
                'carried_interest' => $partial ? $carriedInterest : null,
                'calculated_interest' => $calculated, 'calculated_credit' => $credit, 'depot_balance' => $depot + array_sum($unsettled),
                'depot_earned' => $earned, 'credited_at' => $deferred ? $monthEnd : null, 'settles_at' => $settlesOn,
                'paused' => $pause > 0,
            ];
            if (! $partial && $pause > 0 && --$pause === 0) {
                $recalculate = true;
            }
        }

        return $rows;
    }

    private function depotInterest(int $balance, int $activeDays, int $days, int $rate): int
    {
        return (int) round($balance * $activeDays * $rate / (120000 * $days));
    }

    /** Interest credited at month-end and still held before the associated payment. */
    public function heldCredit(array $schedule, string $date): int
    {
        $held = 0;
        foreach ($schedule as $row) {
            if ($row['depot_earned'] && $row['credited_at'] <= $date && $row['settles_at'] > $date) {
                $held += $row['depot_earned'];
            }
        }

        return $held;
    }
}
