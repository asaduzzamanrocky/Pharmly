<?php

namespace App\Services\Import;

/**
 * Reads the price / pack text of a medicine catalogue, for example
 *   "Unit Price: ৳ 10.00,(30's pack: ৳ 300.00),"      one price per unit, a pack of 30 sold at 300.00
 *   "100 ml bottle: ৳ 40.12"                          one price for the container
 *   "500 mg vial: ৳ 28.43,(5's pack: ৳ 142.15),"      one price per vial, a pack of 5
 *
 * It only reads what is written. It never invents a price or a pack structure:
 *  - several different unit / container prices in one text: price unclear (the row is not imported);
 *  - one pack size N: units_per_strip = N, strips_per_box = 1 (the pack is the strip);
 *  - two pack sizes A < B with B divisible by A: units_per_strip = A, strips_per_box = B / A;
 *  - anything else (three sizes, sizes that do not divide): pack size cannot be worked out: 1 and 1, listed as a gap.
 */
final class PackParser
{
    private const PRICE = '(\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d+(?:\.\d+)?)';

    /**
     * @return array{status:string,reason:?string,unit_price:?int,units_per_strip:int,strips_per_box:int,container:?string,pack_gap:?string,warnings:list<string>}
     *                                                                                                                                                             status: ok | no_price | unclear | zero
     */
    public static function parse(string $text): array
    {
        $out = ['status' => 'ok', 'reason' => null, 'unit_price' => null, 'units_per_strip' => 1, 'strips_per_box' => 1, 'container' => null, 'pack_gap' => null, 'warnings' => []];
        $text = trim(str_replace(["\xC2\xA0", '৳৳'], [' ', '৳'], $text));
        if ($text === '' || ! str_contains($text, '৳')) {
            return ['status' => 'no_price', 'reason' => 'No price in the file'] + $out;
        }

        // Packs: "(30's pack: ৳ 300.00)" (also several, and a thousands comma in the price)
        $packs = [];
        $rest = preg_replace_callback("/\\(\\s*(\\d+)\\s*'?s\\s*pack\\s*:\\s*৳\\s*".self::PRICE.'\\s*\\)/iu', function ($m) use (&$packs) {
            $packs[(int) $m[1]] = self::paisa($m[2]);

            return ' ';
        }, $text);

        // "Unit Price: ৳ 10.00"
        $units = [];
        $rest = preg_replace_callback('/Unit\s*Price\s*:\s*৳\s*'.self::PRICE.'/iu', function ($m) use (&$units) {
            $units[] = self::paisa($m[1]);

            return ' ';
        }, $rest);

        // "100 ml bottle: ৳ 40.12" (a container with its own price)
        $containers = [];
        $rest = preg_replace_callback('/([0-9][^:,]*?)\s*:\s*৳\s*'.self::PRICE.'/u', function ($m) use (&$containers) {
            $containers[] = ['label' => trim($m[1]), 'price' => self::paisa($m[2])];

            return ' ';
        }, $rest);

        $prices = array_merge($units, array_column($containers, 'price'));
        if (! $prices) {
            return ['status' => 'no_price', 'reason' => 'No price could be read from the price text'] + $out;
        }
        if (count(array_unique($prices)) > 1) {
            return ['status' => 'unclear', 'reason' => 'Several different prices in one row (more than one pack size or price): the price is not clear'] + $out;
        }
        if ($prices[0] <= 0) {
            return ['status' => 'zero', 'reason' => 'The price is zero'] + $out;
        }
        $out['unit_price'] = $prices[0];
        $out['container'] = $containers[0]['label'] ?? null;

        ksort($packs);
        $sizes = array_keys($packs);
        foreach ($packs as $n => $p) {
            // A pack should cost about unit price x size; a big difference is only a warning (the unit price is what is stored).
            $expected = $prices[0] * $n;
            if ($expected > 0 && abs($p - $expected) / $expected > 0.02) {
                $out['warnings'][] = "pack of $n costs ".number_format($p / 100, 2).' but unit price x '.$n.' is '.number_format($expected / 100, 2);
            }
        }

        if (count($sizes) === 1) {
            $out['units_per_strip'] = max(1, $sizes[0]);
        } elseif (count($sizes) === 2 && $sizes[0] > 0 && $sizes[1] % $sizes[0] === 0) {
            $out['units_per_strip'] = $sizes[0];
            $out['strips_per_box'] = intdiv($sizes[1], $sizes[0]);
        } elseif (count($sizes) >= 2) {
            $out['pack_gap'] = 'Pack sizes '.implode(', ', $sizes).' do not fit a strip and box: set them by hand';
        }

        return $out;
    }

    /** "1,234.50" => 123450 paisa */
    private static function paisa(string $s): int
    {
        return (int) round((float) str_replace(',', '', $s) * 100);
    }
}
