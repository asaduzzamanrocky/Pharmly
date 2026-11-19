<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Request retention: closing time and the "personal text already blanked" marker.
        Schema::table('medicine_requests', function (Blueprint $table) {
            $table->dateTime('closed_at')->nullable();
            $table->dateTime('scrubbed_at')->nullable();
        });
        DB::table('medicine_requests')->whereIn('status', ['fulfilled', 'cancelled'])->update(['closed_at' => DB::raw('updated_at')]);

        // The Admin-managed list of controlled (narcotic / psychotropic) generics. It is never pre-filled from memory.
        Schema::create('controlled_generics', function (Blueprint $table) {
            $table->id();
            $table->string('name');                                    // generic name as the Admin or the official list wrote it
            $table->string('name_key', 190)->unique();                 // lower case letters and digits only, one entry per name
            $table->foreignId('generic_id')->nullable()->constrained('generics')->nullOnDelete();
            $table->foreignId('drug_class_id')->nullable()->constrained('drug_classes')->nullOnDelete();
            $table->string('source');                                  // where it came from, in the Admin's words
            $table->boolean('is_official')->default(false);            // true only for an import the Admin marked as an official source
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // It starts empty except for the generics of medicines that are ALREADY marked controlled in this database.
        $rows = [];
        $now = now();
        foreach (DB::table('medicines')->where('is_controlled', true)->get(['generic_id', 'generic_name']) as $m) {
            $name = $m->generic_id ? DB::table('generics')->where('id', $m->generic_id)->value('name') : $m->generic_name;
            $key = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string) $name)));
            if ($key === '' || isset($rows[$key])) {
                continue;
            }
            $rows[$key] = [
                'name' => mb_substr((string) $name, 0, 255), 'name_key' => mb_substr($key, 0, 190), 'generic_id' => $m->generic_id,
                'drug_class_id' => $m->generic_id ? DB::table('generics')->where('id', $m->generic_id)->value('drug_class_id') : null,
                'source' => 'Generic of a medicine already marked controlled', 'is_official' => false, 'added_by' => null,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        if ($rows) {
            DB::table('controlled_generics')->insert(array_values($rows));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('controlled_generics');
        Schema::table('medicine_requests', fn (Blueprint $t) => $t->dropColumn(['closed_at', 'scrubbed_at']));
    }
};
