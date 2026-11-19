<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->string('import_ref', 60)->nullable();                         // the id the source file gave this medicine (traceability only)
            $table->boolean('not_in_latest_list')->default(false);                // missing from the latest import file: flagged, never deleted
            $table->boolean('controlled_review')->default(false);                 // an import found its generic on the controlled list: the owner reviews it
            $table->string('controlled_review_reason')->nullable();
        });

        // One row per upload / dry run / apply of a catalogue file (the file itself is kept in private storage).
        Schema::create('medicine_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_name');
            $table->string('file_path');                                          // private disk
            $table->string('file_hash', 64);
            $table->string('file_type', 10);                                      // csv | xlsx
            $table->string('sheet')->nullable();
            $table->json('columns')->nullable();
            $table->json('mapping')->nullable();
            $table->string('mapping_hash', 64)->nullable();
            $table->string('status', 12)->default('uploaded');                    // uploaded | dry_run | applied | failed
            $table->json('report')->nullable();                                   // counts and lists (no personal data: it is a product list)
            $table->string('errors_path')->nullable();                            // CSV of the rows that were not imported
            $table->dateTime('dry_run_at')->nullable();
            $table->dateTime('applied_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_imports');
        Schema::table('medicines', fn (Blueprint $t) => $t->dropColumn(['import_ref', 'not_in_latest_list', 'controlled_review', 'controlled_review_reason']));
    }
};
