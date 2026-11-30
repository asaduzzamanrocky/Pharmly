<?php

namespace App\Services\Store;

use App\Models\Medicine;
use App\Models\StoreAccount;
use App\Models\StoreCartItem;
use App\Services\ControlledList;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The cart of a signed-in customer, so it follows them between devices. It is only a list: nothing is reserved, and every price, quantity limit
 * and "can it be bought" is worked out when it is read, by the same rules as the shop. Checkout still checks everything again (OrderService).
 * A controlled medicine, one held by the catalogue review, one that is no longer active or a pack that is not sold is never kept. Lines nobody
 * touched for 90 days are forgotten: a cart shows what someone was looking for, which is private.
 */
class SavedCart
{
    public const MAX_LINES = 50;

    public const MAX_QUANTITY = 999;

    public const KEEP_DAYS = 90;

    private const STOCK_CAP = 100;       // the same cap as StoreCatalogue

    public function __construct(private StoreCatalogue $catalogue, private ControlledList $controlled) {}

    /** @return array{lines:list<array<string,mixed>>} */
    public function read(StoreAccount $account): array
    {
        StoreCartItem::where('store_account_id', $account->id)->where('updated_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        $items = StoreCartItem::where('store_account_id', $account->id)->with('medicine.generic')->orderBy('id')->get();
        $stock = $this->catalogue->stockFor($items->pluck('medicine_id')->all());
        $rxEnabled = $this->catalogue->rxEnabled();

        $lines = [];
        $drop = [];
        foreach ($items as $item) {
            $m = $item->medicine;
            $sizes = $m?->saleUnitSizes() ?? [];
            if (! $this->mayKeep($m, $item->sale_unit)) {
                $drop[] = $item->id;

                continue;
            }
            $size = $sizes[$item->sale_unit];
            $max = min(intdiv((int) ($stock[$m->id] ?? 0), $size), self::STOCK_CAP);
            $orderable = $m->is_online && (! $m->requires_prescription || $rxEnabled);
            $lines[] = [
                'medicine_id' => $m->id,
                'name' => $m->name,
                'strength' => $m->strength,
                'sale_unit' => $item->sale_unit,
                'quantity' => $item->quantity,
                'price' => Money::fromPaisa(Money::toPaisa($m->selling_price) * $size),
                'max_qty' => $orderable ? $max : 0,
                'requires_prescription' => (bool) $m->requires_prescription,
                'available' => $orderable && $max >= 1,
            ];
        }
        if ($drop) {
            StoreCartItem::whereKey($drop)->delete();
        }

        return ['lines' => $lines];
    }

    private function mayKeep(?Medicine $m, string $unit): bool
    {
        return $m !== null && $m->is_active && isset($m->saleUnitSizes()[$unit])
            && ! $this->controlled->isControlledMedicine($m) && ! $this->controlled->isBlockedOnline($m);
    }

    /** The same medicine and pack once; the last wins. @param  list<array{medicine_id:int,sale_unit:string,quantity:int}>  $items */
    private function unique(array $items): array
    {
        $out = [];
        foreach ($items as $i) {
            $out[$i['medicine_id'].':'.$i['sale_unit']] = ['medicine_id' => (int) $i['medicine_id'], 'sale_unit' => $i['sale_unit'], 'quantity' => min(self::MAX_QUANTITY, max(1, (int) $i['quantity']))];
        }

        return array_slice($out, 0, self::MAX_LINES, true);
    }

    /** The cart becomes exactly these lines (what the customer sees in their browser). */
    public function replace(StoreAccount $account, array $items): array
    {
        $this->write($account, $this->unique($items));

        return $this->read($account);
    }

    /**
     * After signing in: the lines put in the browser before are added to the saved ones. A line in both keeps the larger quantity (so signing in
     * twice never doubles anything).
     */
    public function merge(StoreAccount $account, array $items): array
    {
        $saved = StoreCartItem::where('store_account_id', $account->id)->orderBy('id')->get()->map->only(['medicine_id', 'sale_unit', 'quantity'])->all();
        $all = $this->unique($saved);
        foreach ($this->unique($items) as $key => $i) {
            if (! isset($all[$key]) || $all[$key]['quantity'] < $i['quantity']) {
                $all[$key] = $i;
            }
        }
        $this->write($account, array_slice($all, 0, self::MAX_LINES, true));

        return $this->read($account);
    }

    private function write(StoreAccount $account, array $lines): void
    {
        $medicines = Medicine::with('generic')->whereIn('id', array_column($lines, 'medicine_id'))->get()->keyBy('id');
        $keep = array_filter($lines, fn ($l) => $this->mayKeep($medicines->get($l['medicine_id']), $l['sale_unit']));
        DB::transaction(function () use ($account, $keep) {
            StoreAccount::whereKey($account->id)->lockForUpdate()->first();     // two tabs saving at once go one after the other
            StoreCartItem::where('store_account_id', $account->id)->delete();
            foreach ($keep as $line) {
                StoreCartItem::create($line + ['store_account_id' => $account->id]);
            }
        });
    }

    public function clear(StoreAccount $account): void
    {
        StoreCartItem::where('store_account_id', $account->id)->delete();
    }
}
