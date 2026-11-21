<?php

namespace App\Services;

use App\Models\Medicine;
use App\Support\Money;

/**
 * The catalogue price of a medicine as a SUGGESTED selling price per tablet / strip / box. The catalogue MRP is also the ceiling: the printed MRP is the
 * maximum retail price. Prices in the database are per smallest unit; strip and box are that price times the pack size.
 */
class PriceSuggestion
{
    public function __construct(private BusinessSettings $settings) {}

    /** The suggested price per smallest unit (never above the MRP when there is one). */
    public function perUnit(Medicine $m): string
    {
        $mrp = Money::toPaisa($m->mrp);
        $sell = Money::toPaisa($m->selling_price);
        $paisa = $mrp > 0 ? ($sell > 0 ? min($sell, $mrp) : $mrp) : $sell;

        return Money::fromPaisa($paisa);
    }

    /** @return array{unit:string,strip:?string,box:?string,mrp_unit:string,rounded:bool,sizes:array<string,int>} */
    public function for(Medicine $m): array
    {
        $unit = Money::toPaisa($this->perUnit($m));
        $sizes = $m->saleUnitSizes();
        $round = $this->settings->all()['round_prices_to_taka'] === '1';
        $pack = fn (int $size) => Money::fromPaisa($round ? (int) (round($unit * $size / 100) * 100) : $unit * $size);

        return [
            'unit' => Money::fromPaisa($unit),
            'strip' => isset($sizes['strip']) ? $pack($sizes['strip']) : null,
            'box' => isset($sizes['box']) ? $pack($sizes['box']) : null,
            'mrp_unit' => Money::fromPaisa(Money::toPaisa($m->mrp)),
            'rounded' => $round,
            'sizes' => $sizes,
        ];
    }
}
