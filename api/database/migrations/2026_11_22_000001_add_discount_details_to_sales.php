<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            // Set when the discount was typed as a percentage of the bill (otherwise it was an amount).
            $table->decimal('discount_percent', 5, 2)->nullable();
            // The Manager / Admin who allowed a discount above the shop's maximum percentage.
            $table->foreignId('discount_override_by')->nullable()->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discount_override_by');
            $table->dropColumn('discount_percent');
        });
    }
};
