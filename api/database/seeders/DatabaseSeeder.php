<?php

namespace Database\Seeders;

use App\Services\Storefront\StorefrontContent;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // Model events must stay ON while seeding: they give new batches, movements and sales their branch.
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);
        $this->call(CatalogSeeder::class);
        $this->call(PosDemoSeeder::class);
        app(StorefrontContent::class)->ensure();       // the sample starter storefront (never overwrites)
    }
}
