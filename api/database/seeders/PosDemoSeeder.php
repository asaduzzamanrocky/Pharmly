<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\DrugClass;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Unit;
use App\Services\StockService;
use Illuminate\Database\Seeder;

/**
 * Demo data for trying the POS: generics and drug classes, Bangladeshi brands
 * (prices in BDT per tablet/capsule), pack sizes and a few batches.
 *
 * Try searching: "ace" (no stock -> alternatives), "reset" (only expired stock),
 * "napa" (in stock, sell by tablet / strip / box), "moxacil" (prescription).
 */
class PosDemoSeeder extends Seeder
{
    public function run(): void
    {
        $tablet = Unit::firstOrCreate(['name' => 'Tablet'], ['abbreviation' => 'tab']);
        $capsule = Unit::firstOrCreate(['name' => 'Capsule'], ['abbreviation' => 'cap']);

        $analgesic = DrugClass::firstOrCreate(['name' => 'Analgesic / Antipyretic']);
        $ppi = DrugClass::firstOrCreate(['name' => 'Proton pump inhibitor']);
        $antibiotic = DrugClass::firstOrCreate(['name' => 'Antibiotic']);

        $paracetamol = Generic::firstOrCreate(['name' => 'Paracetamol'], ['drug_class_id' => $analgesic->id]);
        $ibuprofen = Generic::firstOrCreate(['name' => 'Ibuprofen'], ['drug_class_id' => $analgesic->id]);
        $omeprazole = Generic::firstOrCreate(['name' => 'Omeprazole'], ['drug_class_id' => $ppi->id]);
        $esomeprazole = Generic::firstOrCreate(['name' => 'Esomeprazole'], ['drug_class_id' => $ppi->id]);
        $amoxicillin = Generic::firstOrCreate(['name' => 'Amoxicillin'], ['drug_class_id' => $antibiotic->id]);

        $brand = fn (string $name) => Brand::firstOrCreate(['name' => $name], ['country_of_origin' => 'Bangladesh'])->id;

        // name, generic, brand, form, strength, unit, per strip, strips per box, mrp, price, rx, batches
        $rows = [
            ['Paracetamol', $paracetamol, 'Generic', 'Tablet', '500 mg', $tablet, 10, 10, '2.50', '2.00', false,
                [['PCM-A1', 90, 4000], ['PCM-A2', 400, 2000]]],
            ['Napa', $paracetamol, 'Beximco Pharmaceuticals', 'Tablet', '500 mg', $tablet, 10, 10, '1.50', '1.20', false,
                [['NAPA-24A', 40, 40], ['NAPA-24B', 200, 500]]],
            ['Napa Extend', $paracetamol, 'Beximco Pharmaceuticals', 'Tablet', '665 mg', $tablet, 10, 10, '2.40', '2.00', false,
                [['NEXT-01', 300, 500]]],
            ['Ace', $paracetamol, 'Square Pharmaceuticals', 'Tablet', '500 mg', $tablet, 10, 10, '1.50', '1.20', false, []],
            ['Reset', $paracetamol, 'Aristopharma', 'Tablet', '500 mg', $tablet, 10, 10, '1.50', '1.20', false,
                [['RST-OLD', -30, 100]]],
            ['Ibuprofen', $ibuprofen, 'Generic', 'Tablet', '400 mg', $tablet, 10, 5, '2.00', '1.60', false,
                [['IBU-01', 250, 500]]],
            ['Seclo', $omeprazole, 'Square Pharmaceuticals', 'Capsule', '20 mg', $capsule, 10, 3, '6.00', '5.00', false,
                [['SEC-01', 365, 300]]],
            ['Losectil', $omeprazole, 'Eskayef Pharmaceuticals', 'Capsule', '20 mg', $capsule, 10, 3, '6.00', '5.00', false, []],
            ['Maxpro', $esomeprazole, 'Renata', 'Tablet', '20 mg', $tablet, 10, 3, '8.00', '7.00', false,
                [['MXP-01', 300, 300]]],
            ['Moxacil', $amoxicillin, 'Drug International', 'Capsule', '500 mg', $capsule, 8, 5, '12.00', '10.00', true,
                [['MOX-01', 300, 400]]],
        ];

        $stock = app(StockService::class);

        foreach ($rows as [$name, $generic, $brandName, $form, $strength, $unit, $perStrip, $perBox, $mrp, $price, $rx, $batches]) {
            $medicine = Medicine::updateOrCreate(
                ['name' => $name, 'strength' => $strength],
                [
                    'generic_id' => $generic->id,
                    'generic_name' => $generic->name,
                    'brand_id' => $brand($brandName),
                    'dosage_form' => $form,
                    'unit_id' => $unit->id,
                    'units_per_strip' => $perStrip,
                    'strips_per_box' => $perBox,
                    'mrp' => $mrp,
                    'selling_price' => $price,
                    'tax_rate' => '0.00',
                    'requires_prescription' => $rx,
                    'is_controlled' => false,
                    'reorder_level' => 100,
                    'is_online' => true,
                    'is_active' => true,
                ]
            );

            if ($medicine->batches()->exists()) {
                continue;
            }

            foreach ($batches as [$batchNo, $daysToExpiry, $qty]) {
                $stock->receive($medicine, [
                    'batch_no' => $batchNo,
                    'expiry_date' => now()->addDays($daysToExpiry)->toDateString(),
                    'purchase_price' => number_format((float) $price * 0.75, 2, '.', ''),
                    'qty' => $qty,
                ], null, 'Demo stock');
            }
        }
    }
}
