<?php

namespace App\Services;

use App\Models\Medicine;
use App\Models\User;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

/**
 * Rules for the selling price entered when stock is received. A price above the catalogue MRP (the printed maximum retail price) needs a Manager or an
 * Admin and a reason, and is audit-logged, while the Admin setting enforce_mrp_cap is on (the safe default). Making the price the medicine's current
 * selling price is a price change: Manager / Admin only, audit-logged with the old and the new value. Past sales keep the price they were sold at.
 */
class PriceRules
{
    public function __construct(private BusinessSettings $settings, private AuditLogger $audit) {}

    /**
     * @param  array<string,mixed>  $line  selling_price (per smallest unit), price_override_reason, set_current_price
     * @return array{selling_price:?string,mrp:string}
     */
    public function apply(Medicine $m, array $line, User $user, string $field = ''): array
    {
        $prefix = $field === '' ? '' : $field.'.';
        $mrp = Money::toPaisa($m->mrp);
        $raw = $line['selling_price'] ?? null;
        $price = $raw === null || $raw === '' ? null : Money::toPaisa($raw);

        if ($price !== null && $mrp > 0 && $price > $mrp && $this->settings->all()['enforce_mrp_cap'] === '1') {
            $reason = trim((string) ($line['price_override_reason'] ?? ''));
            if (! $user->hasAnyRole(['Admin', 'Manager'])) {
                throw ValidationException::withMessages([$prefix.'selling_price' => __('A price above the catalogue MRP needs a Manager or an Admin.')]);
            }
            if (mb_strlen($reason) < 3) {
                throw ValidationException::withMessages([$prefix.'price_override_reason' => __('Give a reason for a price above the catalogue MRP.')]);
            }
            $this->audit->record('price.above_mrp', $user, $m, "{$m->name}: selling price above the catalogue MRP", [
                'medicine_id' => $m->id, 'mrp' => Money::fromPaisa($mrp), 'selling_price' => Money::fromPaisa($price), 'reason' => mb_substr($reason, 0, 200),
            ]);
        }

        if ($price !== null && ! empty($line['set_current_price']) && Money::toPaisa($m->selling_price) !== $price) {
            if (! $user->hasAnyRole(['Admin', 'Manager'])) {
                throw ValidationException::withMessages([$prefix.'set_current_price' => __('Only a Manager or an Admin can change the selling price of a medicine.')]);
            }
            $old = $m->selling_price;
            $m->update(['selling_price' => Money::fromPaisa($price)]);
            $this->audit->record('medicine.price_changed', $user, $m, "{$m->name}: selling price changed", ['medicine_id' => $m->id, 'changes' => ['selling_price' => ['old' => $old, 'new' => Money::fromPaisa($price)]]]);
        }

        return ['selling_price' => $price === null ? null : Money::fromPaisa($price), 'mrp' => Money::fromPaisa($mrp)];
    }
}
