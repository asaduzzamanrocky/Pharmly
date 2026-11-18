<?php

namespace Tests\Unit;

use App\Support\Vat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VatTest extends TestCase
{
    public function test_inclusive_price_splits_the_gross_into_net_and_vat(): void
    {
        // 115.00 taka inclusive at 15% = 100.00 net + 15.00 VAT.
        $this->assertSame(['net' => 10000, 'tax' => 1500, 'gross' => 11500], Vat::line(11500, 1, 15, true));
    }

    public function test_exclusive_price_adds_vat_on_top(): void
    {
        $this->assertSame(['net' => 10000, 'tax' => 1500, 'gross' => 11500], Vat::line(10000, 1, 15, false));
    }

    public function test_zero_rate_has_no_vat(): void
    {
        $this->assertSame(['net' => 360, 'tax' => 0, 'gross' => 360], Vat::line(120, 3, 0, true));
        $this->assertSame(['net' => 360, 'tax' => 0, 'gross' => 360], Vat::line(120, 3, 0, false));
    }

    #[DataProvider('cases')]
    public function test_net_plus_tax_is_always_gross(int $price, int $qty, float $rate, bool $inclusive): void
    {
        $r = Vat::line($price, $qty, $rate, $inclusive);
        $this->assertSame($r['gross'], $r['net'] + $r['tax']);
        $this->assertGreaterThanOrEqual(0, $r['tax']);
        if ($inclusive) {
            $this->assertSame($price * $qty, $r['gross'], 'inclusive: the customer pays exactly the price');
        } else {
            $this->assertSame($price * $qty, $r['net']);
        }
    }

    public static function cases(): array
    {
        $out = [];
        foreach ([1, 7, 33, 119, 1234, 99999] as $price) {
            foreach ([1, 3, 10, 101] as $qty) {
                foreach ([0.0, 5.0, 15.0] as $rate) {
                    foreach ([true, false] as $inc) {
                        $out["$price x $qty @ $rate ".($inc ? 'incl' : 'excl')] = [$price, $qty, $rate, $inc];
                    }
                }
            }
        }

        return $out;
    }

    public function test_odd_paisa_rounds_to_the_nearest_paisa(): void
    {
        // 1.00 taka inclusive at 5%: 100 * 5 / 105 = 4.76 -> 5 paisa VAT.
        $this->assertSame(['net' => 95, 'tax' => 5, 'gross' => 100], Vat::line(100, 1, 5, true));
        // 0.33 exclusive at 15%: 4.95 -> 5.
        $this->assertSame(['net' => 33, 'tax' => 5, 'gross' => 38], Vat::line(33, 1, 15, false));
    }
}
