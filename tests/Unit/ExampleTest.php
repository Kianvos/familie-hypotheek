<?php

namespace Tests\Unit;

use App\Models\Entry;
use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    public function test_gift_amount_depends_on_the_agreement_for_the_specific_payment(): void
    {
        $payment = new Entry(['kind' => 'payment', 'interest' => 30503, 'amount' => 72800]);
        foreach (['none' => 0, 'interest' => 30503, 'principal' => 42297, 'both' => 72800] as $mode => $agreed) {
            $payment->gift_mode = $mode;
            $this->assertSame($agreed, $payment->agreedGift());
        }
    }
}
