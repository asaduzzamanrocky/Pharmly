<?php

namespace App\Services;

use App\Models\Setting;

/**
 * The shop's details printed on receipts and used as defaults: name, address, BIN,
 * standard VAT rate... Stored in the `settings` table as key / value rows.
 */
class BusinessSettings
{
    /** key => default. These are the only keys the API reads or writes. */
    public const DEFAULTS = [
        'shop_name' => 'PharmaFlow Pharmacy',
        'shop_address' => '',
        'shop_phone' => '',
        'bin' => '',                         // Business Identification Number (NBR)
        'licence_no' => '',                  // DGDA drug licence number
        'vat_rate' => '0.00',                // standard VAT % (default for new medicines)
        'prices_include_vat' => '1',         // 1 = a price already contains VAT (shown inside it); 0 = VAT is added on top
        'max_discount_percent' => '10',      // largest bill discount (%) a cashier / pharmacist may give; Manager / Admin can go higher
        'default_reorder_level' => '10',     // prefilled reorder level for new medicines
        'online_branch_id' => '0',           // the branch whose stock serves the online store (0 = the main branch)
        'session_timeout_minutes' => '120',  // a browser session is signed out after this many idle minutes
        'tax_invoice_enabled' => '0',        // 1 = the receipt is titled TAX INVOICE (only when the shop may issue one)
        'receipt_footer' => 'Thank you for your purchase!',
        'rx_image_to_ai_enabled' => '0',     // 1 = an uploaded prescription image may be sent to the AI provider to be read (a pharmacist still verifies)
        'online_rx_enabled' => '0',          // 1 = prescription medicines may be ordered online (DGDA rules confirmed)
        'cash_paid_affects_shift' => '0',    // 1 = cash paid to suppliers / for expenses while a shift is open reduces that shift's expected cash
        'credit_limit_enabled' => '0',       // 1 = sales on account are checked against the customer's credit limit
        'default_credit_limit' => '0.00',    // BDT limit for customers who have none of their own (0 = no credit allowed)
        'chat_retention_days' => '90',       // customer chat messages older than this lose their text (rows kept); minimum 30
        'request_retention_days' => '90',    // closed (fulfilled / cancelled) medicine requests older than this, counted from closing, lose name, phone and note; minimum 30
        'task_note_retention_days' => '90',  // closed agent tasks older than this (counted from closing) lose notes and personal text; minimum 30
        'audit_retention_days' => '365',     // audit rows older than this lose personal free text (never deleted); minimum 90
        'delivery_zones_enabled' => '0',     // 1 = online delivery uses zones, partners and rates (an order needs a deliverable area or pickup); 0 = the flat delivery_fee below
        'shop_name_bn' => '',                // the shop name in Bangla (shown when the language is Bangla)
        'whatsapp' => '',                    // Bangladesh mobile number, stored as 01XXXXXXXXX
        'shop_email' => '',
        'map_url' => '',                     // https link to the shop on a map
        'opening_hours' => '',               // JSON: per day closed / 24h / open and close (see ShopIdentity)
        'social_facebook' => '', 'social_instagram' => '', 'social_youtube' => '', 'social_tiktok' => '',
        'logo_path' => '', 'favicon_path' => '',   // files on the private disk, served by GET /api/store/branding/{logo|favicon}
        'catalogue_verified' => '0',         // 1 = the owner confirms the medicine catalogue is the verified list (not the development test catalogue); go-live checklist
        'vat_confirmed' => '0',              // 1 = the accountant confirmed the VAT mode and the VAT on the delivery charge; go-live checklist
        'round_prices_to_taka' => '0',       // 1 = suggested strip and box prices are rounded to whole taka (the per-tablet price is never rounded)
        'enforce_mrp_cap' => '1',            // 1 (safe default) = a selling price above the catalogue MRP needs a Manager / Admin and a reason
        'bangla_digits' => '0',              // 1 = Bangla numerals (০-৯) are shown when the language is Bangla; 0 (default) = 0-9 as today
        'delivery_fee' => '60.00',           // flat home-delivery fee in BDT for online orders
    ];

    public function pricesIncludeVat(): bool
    {
        return $this->all()['prices_include_vat'] === '1';
    }

    /** @return array<string,string> */
    public function all(): array
    {
        $stored = Setting::whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key')->all();

        $out = [];
        foreach (self::DEFAULTS as $key => $default) {
            $out[$key] = (string) ($stored[$key] ?? $default);
        }

        return $out;
    }

    /**
     * @param  array<string,mixed>  $values  only known keys are saved
     * @return array<string,string>
     */
    public function update(array $values): array
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value === null ? '' : (string) $value]);
        }

        return $this->all();
    }
}
