<?php

namespace Database\Seeders;

use App\Models\Batch;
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
 *
 * `php artisan pos:demo --fresh` resets the demo stock. It recognises demo rows by
 * the medicine name + strength and batch numbers listed in DATA, so anything else
 * in the database is never touched.
 */
class PosDemoSeeder extends Seeder
{
    /** generic => drug class */
    public const GENERICS = [
        'Paracetamol' => 'Analgesic / Antipyretic',
        'Ibuprofen' => 'Analgesic / Antipyretic',
        'Omeprazole' => 'Proton pump inhibitor',
        'Esomeprazole' => 'Proton pump inhibitor',
        'Amoxicillin' => 'Antibiotic',
    ];

    /**
     * name, strength, generic, brand, form, unit, units per strip, strips per box,
     * mrp, price (per unit), prescription only, batches [batch no, days to expiry, qty]
     */
    public const DATA = [
        ['Paracetamol', '500 mg', 'Paracetamol', 'Generic', 'Tablet', 'Tablet', 10, 10, '2.50', '2.00', false,
            [['PCM-A1', 90, 4000], ['PCM-A2', 400, 2000]]],
        ['Napa', '500 mg', 'Paracetamol', 'Beximco Pharmaceuticals', 'Tablet', 'Tablet', 10, 10, '1.50', '1.20', false,
            [['NAPA-24A', 40, 40], ['NAPA-24B', 200, 500]]],
        ['Napa Extend', '665 mg', 'Paracetamol', 'Beximco Pharmaceuticals', 'Tablet', 'Tablet', 10, 10, '2.40', '2.00', false,
            [['NEXT-01', 300, 500]]],
        ['Ace', '500 mg', 'Paracetamol', 'Square Pharmaceuticals', 'Tablet', 'Tablet', 10, 10, '1.50', '1.20', false, []],
        ['Reset', '500 mg', 'Paracetamol', 'Aristopharma', 'Tablet', 'Tablet', 10, 10, '1.50', '1.20', false,
            [['RST-OLD', -30, 100]]],
        ['Ibuprofen', '400 mg', 'Ibuprofen', 'Generic', 'Tablet', 'Tablet', 10, 5, '2.00', '1.60', false,
            [['IBU-01', 250, 500]]],
        ['Seclo', '20 mg', 'Omeprazole', 'Square Pharmaceuticals', 'Capsule', 'Capsule', 10, 3, '6.00', '5.00', false,
            [['SEC-01', 365, 300]]],
        ['Losectil', '20 mg', 'Omeprazole', 'Eskayef Pharmaceuticals', 'Capsule', 'Capsule', 10, 3, '6.00', '5.00', false, []],
        ['Maxpro', '20 mg', 'Esomeprazole', 'Renata', 'Tablet', 'Tablet', 10, 3, '8.00', '7.00', false,
            [['MXP-01', 300, 300]]],
        ['Moxacil', '500 mg', 'Amoxicillin', 'Drug International', 'Capsule', 'Capsule', 8, 5, '12.00', '10.00', true,
            [['MOX-01', 300, 400]]],
    ];

    /** @return array<int,array{0:string,1:string,2:string}> [medicine name, strength, batch no] */
    public static function batchKeys(): array
    {
        $keys = [];
        foreach (self::DATA as $row) {
            foreach ($row[11] as $batch) {
                $keys[] = [$row[0], $row[1], $batch[0]];
            }
        }

        return $keys;
    }

    public function run(): void
    {
        $classes = [];
        foreach (self::GENERICS as $generic => $class) {
            $classes[$generic] = DrugClass::firstOrCreate(['name' => $class]);
            Generic::firstOrCreate(['name' => $generic], ['drug_class_id' => $classes[$generic]->id]);
        }

        $stock = app(StockService::class);

        foreach (self::DATA as [$name, $strength, $generic, $brand, $form, $unit, $perStrip, $perBox, $mrp, $price, $rx, $batches]) {
            $genericModel = Generic::where('name', $generic)->firstOrFail();

            $medicine = Medicine::updateOrCreate(
                ['name' => $name, 'strength' => $strength],
                [
                    'generic_id' => $genericModel->id,
                    'generic_name' => $genericModel->name,
                    'brand_id' => Brand::firstOrCreate(['name' => $brand], ['country_of_origin' => 'Bangladesh'])->id,
                    'dosage_form' => $form,
                    'unit_id' => Unit::firstOrCreate(['name' => $unit], ['abbreviation' => strtolower(substr($unit, 0, 3))])->id,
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

            foreach ($batches as [$batchNo, $daysToExpiry, $qty]) {
                if (Batch::where('medicine_id', $medicine->id)->where('batch_no', $batchNo)->exists()) {
                    continue;
                }

                $stock->receive($medicine, [
                    'batch_no' => $batchNo,
                    'expiry_date' => now()->addDays($daysToExpiry)->toDateString(),
                    'purchase_price' => number_format((float) $price * 0.75, 2, '.', ''),
                    'qty' => $qty,
                ], null, 'Demo stock', null, skipPackCheck: true);   // dev-only demo data: never run on a real shop, so it does not ask the pack-size question
            }
        }
    }
}
