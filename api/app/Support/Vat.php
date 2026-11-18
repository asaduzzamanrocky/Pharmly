<?php

namespace App\Support;

/**
 * The one place VAT is worked out (POS, online orders, receipts, later the reports), in whole paisa.
 *
 * - Prices INCLUDE VAT (the default; a medicine's price is what the customer pays):
 *   gross = price x quantity, VAT = gross x rate / (100 + rate), net = gross - VAT.
 * - Prices EXCLUDE VAT: net = price x quantity, VAT = net x rate / 100, gross = net + VAT.
 *
 * Either way `net + tax = gross`, which is what the customer pays for the line.
 */
final class Vat
{
    /**
     * @return array{net:int,tax:int,gross:int}
     */
    public static function line(int $unitPricePaisa, int $quantity, float|string $ratePercent, bool $pricesIncludeVat): array
    {
        $rate = (float) $ratePercent;
        $base = $unitPricePaisa * $quantity;

        if ($pricesIncludeVat) {
            $tax = (int) round($base * $rate / (100 + $rate));

            return ['net' => $base - $tax, 'tax' => $tax, 'gross' => $base];
        }

        $tax = (int) round($base * $rate / 100);

        return ['net' => $base, 'tax' => $tax, 'gross' => $base + $tax];
    }
}
