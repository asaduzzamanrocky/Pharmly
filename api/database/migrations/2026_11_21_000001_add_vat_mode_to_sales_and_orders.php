<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Remembers the VAT mode in force when the sale / order was made, so a reprint, a return or a
        // report never changes if the shop later flips the setting. Everything made before this
        // column existed added VAT on top of the price, so those rows stay `false`.
        foreach (['sales', 'orders'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->boolean('prices_include_vat')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['sales', 'orders'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('prices_include_vat');
            });
        }
    }
};
