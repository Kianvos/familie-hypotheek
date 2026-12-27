<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['created_by', 'kind', 'date', 'period', 'gift_period', 'amount', 'interest', 'depot_credit', 'gift_mode', 'automatic', 'confirmed', 'note'])]
class Entry extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['automatic' => 'boolean', 'confirmed' => 'boolean'];
    }

    /** The stored payment is gross, so a depot credit never reduces principal repaid. */
    public function netAmount(): int
    {
        return $this->kind === 'payment' ? $this->amount - $this->depot_credit : $this->amount;
    }

    public function repayment(): int
    {
        return in_array($this->kind, ['payment', 'extra']) ? $this->amount - $this->interest : 0;
    }

    public function agreedGift(): int
    {
        return self::giftFor($this->gift_mode, $this->interest, $this->repayment());
    }

    public static function giftFor(string $mode, int $interest, int $principal): int
    {
        return match ($mode) {
            'interest' => $interest,
            'principal' => $principal,
            'both' => $interest + $principal,
            default => 0
        };
    }
}
