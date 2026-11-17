<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->foreignId('generic_id')->nullable()->constrained('generics')->nullOnDelete();
            // Stock and price are kept per smallest unit (one tablet / capsule / bottle).
            // A strip holds `units_per_strip` units; a box holds `strips_per_box` strips.
            $table->unsignedInteger('units_per_strip')->default(1);
            $table->unsignedInteger('strips_per_box')->default(1);
        });

        // Turn the free-text generic names already in the catalogue into generics rows.
        $now = now();
        $names = DB::table('medicines')->whereNotNull('generic_name')->where('generic_name', '!=', '')
            ->distinct()->pluck('generic_name');

        foreach ($names as $name) {
            $id = DB::table('generics')->where('name', $name)->value('id')
                ?? DB::table('generics')->insertGetId(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('medicines')->where('generic_name', $name)->update(['generic_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('generic_id');
            $table->dropColumn(['units_per_strip', 'strips_per_box']);
        });
    }
};
