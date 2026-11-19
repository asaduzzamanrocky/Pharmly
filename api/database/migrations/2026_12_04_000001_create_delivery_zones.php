<?php

use App\Support\BangladeshLocations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where we deliver: divisions, districts and (imported) areas / upazilas.
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);                                          // division | district | area
            $table->string('name');
            $table->string('name_key', 190);
            $table->string('name_bn')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('locations')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['type', 'parent_id', 'name_key']);
            $table->index(['type', 'parent_id']);
        });

        $now = now();
        foreach (BangladeshLocations::DIVISIONS as $division => $districts) {
            $divisionId = DB::table('locations')->insertGetId(['type' => 'division', 'name' => $division, 'name_key' => BangladeshLocations::key($division), 'created_at' => $now, 'updated_at' => $now]);
            DB::table('locations')->insert(array_map(fn ($d) => [
                'type' => 'district', 'name' => $d, 'name_key' => BangladeshLocations::key($d), 'parent_id' => $divisionId, 'created_at' => $now, 'updated_at' => $now,
            ], $districts));
        }

        Schema::create('delivery_partners', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 12);                                          // own_riders | courier
            $table->string('courier_key', 20)->nullable();                       // a key of CourierProvider: manual, pathao, steadfast, redx
            $table->boolean('is_active')->default(true);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind', 8);                                           // inside (the shop's own district) | outside
            $table->boolean('is_serviceable')->default(true);
            $table->foreignId('delivery_partner_id')->nullable()->constrained('delivery_partners')->nullOnDelete();
            $table->boolean('cod_allowed')->default(true);
            $table->decimal('free_delivery_threshold', 12, 2)->nullable();       // order value from which delivery is free
            $table->string('estimated_time', 60)->nullable();                    // shown to the customer, e.g. "1-2 days"
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // A location belongs to at most one zone (so the zone for an address is never ambiguous).
        Schema::create('delivery_zone_locations', function (Blueprint $table) {
            $table->foreignId('delivery_zone_id')->constrained('delivery_zones')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->primary(['delivery_zone_id', 'location_id']);
            $table->unique('location_id');
        });

        // Charges, kept with the day they start so an old order keeps the charge it was given (the order also stores its own copy).
        Schema::create('delivery_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_zone_id')->constrained('delivery_zones')->cascadeOnDelete();
            $table->decimal('base_charge', 10, 2);
            $table->decimal('extra_per_item', 10, 2)->default(0);                // for every item after the first
            $table->date('effective_from');                                      // the shop's calendar day
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['delivery_zone_id', 'effective_from']);
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->foreignId('district_id')->nullable()->constrained('locations')->nullOnDelete();   // the shop's own district ("inside city")
        });

        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->foreignId('district_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('locations')->nullOnDelete();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('delivery_zone_id')->nullable()->constrained('delivery_zones')->nullOnDelete();
            $table->foreignId('delivery_partner_id')->nullable()->constrained('delivery_partners')->nullOnDelete();
            $table->string('delivery_zone_name')->nullable();                    // copies: the zone may be renamed or removed later
            $table->string('delivery_eta', 60)->nullable();
            $table->string('ship_division')->nullable();
            $table->string('ship_district')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivery_zone_id');
            $table->dropConstrainedForeignId('delivery_partner_id');
            $table->dropColumn(['delivery_zone_name', 'delivery_eta', 'ship_division', 'ship_district']);
        });
        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('district_id');
            $table->dropConstrainedForeignId('area_id');
        });
        Schema::table('branches', fn (Blueprint $t) => $t->dropConstrainedForeignId('district_id'));
        Schema::dropIfExists('delivery_rates');
        Schema::dropIfExists('delivery_zone_locations');
        Schema::dropIfExists('delivery_zones');
        Schema::dropIfExists('delivery_partners');
        Schema::dropIfExists('locations');
    }
};
