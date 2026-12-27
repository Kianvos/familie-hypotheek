<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['owner_id', 'kind', 'name', 'address', 'purpose', 'reference', 'principal', 'initial_draw', 'depot_mode', 'depot_rate', 'depot_settlement', 'rate', 'months', 'method', 'start', 'day', 'arrears', 'automatic', 'auto_from', 'gift_mode', 'share', 'terms', 'changes', 'skipped'])]
class Loan extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['arrears' => 'boolean', 'automatic' => 'boolean', 'changes' => 'array', 'skipped' => 'array'];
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
