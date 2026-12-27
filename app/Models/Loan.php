<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['owner_id', 'kind', 'name', 'address', 'purpose', 'reference', 'principal', 'initial_draw', 'depot_mode', 'depot_rate', 'depot_settlement', 'rate', 'months', 'method', 'start', 'day', 'arrears', 'combine_first_payment', 'automatic', 'auto_from', 'gift_mode', 'share', 'terms', 'changes', 'skipped'])]
class Loan extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['arrears' => 'boolean', 'combine_first_payment' => 'boolean', 'automatic' => 'boolean', 'changes' => 'array', 'skipped' => 'array'];
    }

    public function combinesFirstPayment(): bool
    {
        return $this->combine_first_payment && ! str_ends_with($this->start, '-01');
    }

    public function scheduleMonthsFrom(string $period): int
    {
        $partial = $this->combinesFirstPayment() && $period === substr($this->start, 0, 7);

        return ($this->getAttribute('changes')[$period]['months'] ?? $this->months) + (int) $partial;
    }

    public function lastPeriod(): string
    {
        $changes = $this->getAttribute('changes');
        $period = $changes ? max(array_keys($changes)) : substr($this->start, 0, 7);

        return CarbonImmutable::parse($period.'-01')->addMonths($this->scheduleMonthsFrom($period) - 1)->format('Y-m');
    }

    public function depotTotal(): int
    {
        return $this->principal - $this->initial_draw;
    }

    public function fullDebt(): bool
    {
        return $this->depot_mode === 'full' && $this->depotTotal() > 0;
    }

    public function deferredCredit(): bool
    {
        return $this->fullDebt() && $this->depot_settlement === 'next';
    }

    public function openingDebt(): int
    {
        return $this->fullDebt() ? $this->principal : $this->initial_draw;
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class)->orderBy('id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class)->orderByDesc('date')->orderByDesc('id');
    }

    /** Access is per loan. A family link never grants access to the bank loan. */
    public static function visibleTo(User $user, ?string $role = null): Builder
    {
        return self::whereHas('participants', fn (Builder $member) => $member
            ->whereIn('user_id', $user->household())
            ->when($role, fn (Builder $query) => $query->where('role', $role))
            ->where(fn (Builder $query) => $query->where('role', 'borrower')->orWhere('loans.kind', 'family'))
        );
    }

    public function names(string $role): string
    {
        return $this->participants->where('role', $role)->implode('name', ' & ');
    }
}
