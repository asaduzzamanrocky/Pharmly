<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each batch keeps the MRP and selling price it was received with (per smallest unit); a medicine gets optional short texts of its own. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', function (Blueprint $t) {
            $t->decimal('mrp', 12, 2)->nullable()->after('purchase_price');
            $t->decimal('selling_price', 12, 2)->nullable()->after('mrp');
        });
        Schema::table('medicines', function (Blueprint $t) {
            $t->text('short_description')->nullable();
            $t->text('pack_details')->nullable();
            $t->text('storage_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('batches', fn (Blueprint $t) => $t->dropColumn(['mrp', 'selling_price']));
        Schema::table('medicines', fn (Blueprint $t) => $t->dropColumn(['short_description', 'pack_details', 'storage_note']));
    }
};
