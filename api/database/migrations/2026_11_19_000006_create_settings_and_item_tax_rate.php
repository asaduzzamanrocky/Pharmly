<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::table('sale_items', function (Blueprint $table) {
            // The VAT rate that applied when the item was sold, so a receipt reprinted
            // years later still shows it even if the medicine's rate changes.
            $table->decimal('tax_rate', 5, 2)->default(0);
        });

        // Sales made before this column existed: use the medicine's rate (best available).
        DB::table('sale_items')->orderBy('id')->each(function ($item) {
            $rate = DB::table('medicines')->where('id', $item->medicine_id)->value('tax_rate');
            if ($rate !== null) {
                DB::table('sale_items')->where('id', $item->id)->update(['tax_rate' => $rate]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('tax_rate');
        });
        Schema::dropIfExists('settings');
    }
};
