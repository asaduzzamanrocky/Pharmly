<?php

namespace App\Support;

/**
 * Money is calculated in whole paisa (integers) and stored as DECIMAL(12,2).
 * Never do arithmetic on floats.
 */
final class Money
{
    /** "12.50" (or 12.5) -> 1250 */
    public static function toPaisa(string|int|float|null $amount): int
    {
        return (int) str_replace('.', '', number_format((float) $amount, 2, '.', ''));
    }

    /** 1250 -> "12.50" */
    public static function fromPaisa(int $paisa): string
    {
        $sign = $paisa < 0 ? '-' : '';
        $paisa = abs($paisa);

        return sprintf('%s%d.%02d', $sign, intdiv($paisa, 100), $paisa % 100);
    }
}
