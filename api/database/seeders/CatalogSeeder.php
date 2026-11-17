<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Medicine;
use App\Models\Supplier;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $capsule = Unit::firstOrCreate(['name' => 'Capsule', 'abbreviation' => 'cap']);
        $tablet = Unit::firstOrCreate(['name' => 'Tablet', 'abbreviation' => 'tab']);
        $bottle = Unit::firstOrCreate(['name' => 'Bottle', 'abbreviation' => 'btl']);

        $pharma = Brand::firstOrCreate(['name' => 'Square Pharmaceuticals', 'country_of_origin' => 'Bangladesh']);
        $bexim = Brand::firstOrCreate(['name' => 'Beximco Pharmaceuticals', 'country_of_origin' => 'Bangladesh']);
        $generic = Brand::firstOrCreate(['name' => 'Generic', 'country_of_origin' => 'Bangladesh']);

        $adult = Category::firstOrCreate(['name' => 'Adult Care', 'parent_id' => null]);
        $painRelief = Category::firstOrCreate(['name' => 'Pain Relief', 'parent_id' => $adult->id]);
        $vitamins = Category::firstOrCreate(['name' => 'Vitamins', 'parent_id' => $adult->id]);

        Supplier::firstOrCreate([
            'name' => 'Dhaka Medical Supply',
            'contact_person' => 'Rafiq Uddin',
            'phone' => '+8801712345678',
            'email' => 'orders@dhakamedical.com',
            'address' => 'Motijheel, Dhaka',
            'is_active' => true,
        ]);

        Medicine::firstOrCreate(
            ['name' => 'Paracetamol'],
            [
                'generic_name' => 'Acetaminophen',
                'brand_id' => $generic->id,
                'category_id' => $painRelief->id,
                'dosage_form' => 'Tablet',
                'strength' => '500 mg',
                'unit_id' => $tablet->id,
                'barcode' => 'PAR500TAB',
                'requires_prescription' => false,
                'is_controlled' => false,
                'mrp' => '2.50',
                'selling_price' => '2.00',
                'tax_rate' => '0.00',
                'reorder_level' => 100,
                'is_online' => true,
                'is_active' => true,
            ]
        );

        Medicine::firstOrCreate(
            ['name' => 'Cough Syrup'],
            [
                'generic_name' => 'Dextromethorphan Syrup',
                'brand_id' => $pharma->id,
                'category_id' => $adult->id,
                'dosage_form' => 'Syrup',
                'strength' => '120 ml',
                'unit_id' => $bottle->id,
                'barcode' => 'COUGH120ML',
                'requires_prescription' => false,
                'is_controlled' => false,
                'mrp' => '180.00',
                'selling_price' => '165.00',
                'tax_rate' => '5.00',
                'reorder_level' => 30,
                'is_online' => true,
                'is_active' => true,
            ]
        );

        Medicine::firstOrCreate(
            ['name' => 'Vitamin C'],
            [
                'generic_name' => 'Ascorbic Acid',
                'brand_id' => $bexim->id,
                'category_id' => $vitamins->id,
                'dosage_form' => 'Tablet',
                'strength' => '500 mg',
                'unit_id' => $tablet->id,
                'barcode' => 'VITC500',
                'requires_prescription' => false,
                'is_controlled' => false,
                'mrp' => '12.00',
                'selling_price' => '10.50',
                'tax_rate' => '0.00',
                'reorder_level' => 75,
                'is_online' => true,
                'is_active' => true,
            ]
        );
    }
}
