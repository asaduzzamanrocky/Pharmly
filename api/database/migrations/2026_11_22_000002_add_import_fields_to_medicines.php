<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->string('dgda_reg_no', 60)->nullable();
            // Hash of brand name + strength + dosage form + manufacturer, set by `medicine:import`, so a
            // second run finds the same medicine instead of making a duplicate. Null for hand-made rows.
            $table->string('import_key', 40)->nullable()->index();
            // Search by name is the most common lookup (POS, store, import).
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->dropIndex(['name']);
            $table->dropIndex(['import_key']);
            $table->dropColumn(['dgda_reg_no', 'import_key']);
        });
    }
};
