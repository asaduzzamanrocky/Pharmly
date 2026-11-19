<?php

namespace App\Services\Import;

/**
 * Reads the price / pack text of a medicine catalogue, for example
 *   "Unit Price: ৳ 10.00,(30's pack: ৳ 300.00),"      one price per unit, a pack of 30 sold at 300.00
 *   "100 ml bottle: ৳ 40.12"                          one price for the container
 *   "250 mg vial: ৳ 55.00,500 mg vial: ৳ 95.00"       two different containers: two medicines
 *
 * It only reads what is written. It never invents a price, a label or a pack structure.
 *
 * The text is cut into GROUPS: a "Unit Price" or a container price, with the "(N's pack: price)" entries that follow it.
 * Groups with the same label and price are one group (their pack sizes are merged). When several different groups remain, the row
 * is SPLIT into one medicine per group, but only if every group has its own label (the container text, or "N's pack" taken from its
 * smallest pack); otherwise the row cannot be split safely and is not imported.
 *
 * Per group: one pack size N gives units_per_strip = N and strips_per_box = 1 (the pack is the strip); two sizes A < B with B divisible
 * by A give A and B / A; any other set of sizes is a pack gap (1 and 1, listed for a person to fix).
 */
final class PackParser
{
    private const PRICE = '(\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d+(?:\.\d+)?)';

    /**
     * @return array{status:string,reason:?string,split:bool,variants:list<array{label:?string,identity:string,container:?string,unit_price:int,units_per_strip:int,strips_per_box:int,pack_gap:?string,warnings:list<string>,packs:array<int,int>}>}
     *                                                                                                                                                                                                                                                status: ok | no_price | unclear | zero
     */
    public static function parse(string $text): array
    {
        $fail = fn (string $status, string $reason) => ['status' => $status, 'reason' => $reason, 'split' => false, 'variants' => []];
        $text = trim(str_replace(["\xC2\xA0", '৳৳'], [' ', '৳'], $text));
        if ($text === '' || ! str_contains($text, '৳')) {
            return $fail('no_price', 'No price in the file');
        }

        $price = self::PRICE;
        $re = "/\\(\\s*(\\d+)\\s*'?s\\s*pack\\s*:\\s*৳\\s*$price\\s*\\)|Unit\\s*Price\\s*:\\s*৳\\s*$price|([A-Za-z0-9][^:()৳]*?)\\s*:\\s*৳\\s*$price/iu";
        if (! preg_match_all($re, $text, $all, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL)) {
            return $fail('no_price', 'No price could be read from the price text');
        }

        $groups = [];
        foreach ($all as $m) {
            if ($m[1] !== null) {                                   // a pack entry belongs to the group before it
                if (! $groups) {
                    return $fail('unclear', 'A pack price comes before any unit or container price');
                }
                $groups[array_key_last($groups)]['packs'][(int) $m[1]] = self::paisa($m[2]);
            } elseif ($m[3] !== null) {                             // "Unit Price: ৳ x"
                $groups[] = ['label' => null, 'price' => self::paisa($m[3]), 'packs' => []];
            } else {                                                // "100 ml bottle: ৳ x"
                $groups[] = ['label' => trim(preg_replace('/\s+/u', ' ', (string) $m[4])), 'price' => self::paisa($m[5]), 'packs' => []];
            }
        }

        // Same label and price: one group.
        $merged = [];
        foreach ($groups as $g) {
            $k = mb_strtolower((string) $g['label']).'|'.$g['price'];
            if (isset($merged[$k])) {
                $merged[$k]['packs'] += $g['packs'];
            } else {
                $merged[$k] = $g;
            }
        }
        $groups = array_values($merged);

        foreach ($groups as $g) {
            if ($g['price'] <= 0) {
                return $fail('zero', 'The price is zero');
            }
        }

        $split = count($groups) > 1;
        $variants = [];
        $labels = [];
        foreach ($groups as $g) {
            ksort($g['packs']);
            $sizes = array_keys($g['packs']);
            $label = $g['label'];
            if ($split && $label === null) {
                $label = $sizes ? $sizes[0]."'s pack" : null;          // taken from the file's own pack text
            }
            if ($split) {
                if ($label === null || isset($labels[mb_strtolower($label)])) {
                    return $fail('unclear', 'The row has several prices that cannot be told apart by a size or pack label: it cannot be split safely');
                }
                $labels[mb_strtolower($label)] = true;
            }

            $units = 1;
            $strips = 1;
            $gap = null;
            $warnings = [];
            foreach ($g['packs'] as $n => $p) {
                $expected = $g['price'] * $n;
                if ($expected > 0 && abs($p - $expected) / $expected > 0.02) {
                    $warnings[] = "pack of $n costs ".number_format($p / 100, 2).' but unit price x '.$n.' is '.number_format($expected / 100, 2);
                }
            }
            if (count($sizes) === 1) {
                $units = max(1, $sizes[0]);
            } elseif (count($sizes) === 2 && $sizes[0] > 0 && $sizes[1] % $sizes[0] === 0) {
                $units = $sizes[0];
                $strips = intdiv($sizes[1], $sizes[0]);
            } elseif (count($sizes) >= 2) {
                $gap = 'Pack sizes '.implode(', ', $sizes).' do not fit a strip and box: set them by hand';
            }

            $variants[] = [
                'label' => $split ? $label : null,
                // What tells this pack apart from another pack of the same brand: the container text, else the pack sizes.
                'identity' => $g['label'] !== null ? mb_strtolower($g['label']) : ($split ? mb_strtolower((string) $label) : 'unit:'.implode(',', $sizes)),
                'container' => $g['label'],
                'unit_price' => $g['price'], 'units_per_strip' => $units, 'strips_per_box' => $strips, 'pack_gap' => $gap, 'warnings' => $warnings, 'packs' => $g['packs'],
            ];
        }

        return ['status' => 'ok', 'reason' => null, 'split' => $split, 'variants' => $variants];
    }

    /** "1,234.50" => 123450 paisa */
    private static function paisa(string $s): int
    {
        return (int) round((float) str_replace(',', '', $s) * 100);
    }
}
