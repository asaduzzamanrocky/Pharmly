<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medicine pictures get a provenance record and a review state (pending / approved / rejected). A medicine can have several records (candidates),
 * of which at most one is approved; a record can also belong to a GENERIC (an illustration, never a photo of a specific brand). Only approved
 * records are ever public. Photos that existed before were uploaded by the shop's own staff and were already public: they stay approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_import_batches', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 10);                              // zip | fetch
            $t->string('status', 10)->default('preview');        // preview | applied | undone
            $t->string('source_name', 150)->default('');
            $t->string('permission_note', 500)->default('');     // the written permission, as the Admin described it (also in the audit log)
            $t->string('licence_note', 300)->default('');
            $t->boolean('approve_all')->default(false);
            $t->json('report')->nullable();                      // preview rows (zip) or result rows (fetch)
            $t->json('counts')->nullable();
            $t->string('report_path', 200)->nullable();          // CSV on the private disk
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('applied_at')->nullable();
            $t->timestamp('undone_at')->nullable();
            $t->timestamps();
        });

        // MariaDB / MySQL need an index on a foreign key column: add the plain one before the unique one is dropped.
        Schema::table('medicine_images', fn (Blueprint $t) => $t->index('medicine_id', 'medicine_images_medicine_index'));
        Schema::table('medicine_images', fn (Blueprint $t) => $t->dropUnique(['medicine_id']));
        Schema::table('medicine_images', fn (Blueprint $t) => $t->unsignedBigInteger('medicine_id')->nullable()->change());

        Schema::table('medicine_images', function (Blueprint $t) {
            $t->foreignId('generic_id')->nullable()->constrained('generics')->cascadeOnDelete();
            $t->string('status', 10)->default('pending')->index();
            $t->string('source', 30)->default('own_photo');      // own_photo | manufacturer_permission | wikimedia_commons | dailymed | zip_import
            $t->string('source_url', 500)->nullable();
            $t->string('author', 200)->nullable();
            $t->string('licence_code', 30)->nullable();          // pd | cc0 | cc-by-4.0 ... (open sources only)
            $t->string('licence_name', 100)->nullable();
            $t->string('licence_url', 300)->nullable();
            $t->string('attribution_text', 500)->nullable();     // shown on the product page when the licence needs it
            $t->timestamp('retrieved_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->char('perceptual_hash', 16)->nullable()->index();
            $t->string('original_path', 200)->nullable();        // the file as received, private
            $t->json('formats')->nullable();                     // public formats made, e.g. ["jpg","webp","avif"]
            $t->string('confidence', 10)->nullable();            // high | medium | manual
            $t->string('match_note', 500)->nullable();
            $t->string('match_form', 20)->nullable();            // generic illustrations: the dosage-form kind they may illustrate
            $t->string('match_strength', 60)->nullable();
            $t->string('review_note', 500)->nullable();
            $t->foreignId('batch_id')->nullable()->constrained('image_import_batches')->nullOnDelete();
            $t->unsignedBigInteger('replaced_image_id')->nullable();   // the approved picture this one took the place of (so an undo can restore it)
            $t->index(['generic_id', 'status'], 'medicine_images_generic_status');
        });

        // The photos that exist were made or supplied by the shop's staff and are already shown.
        DB::table('medicine_images')->update([
            'status' => 'approved', 'source' => 'own_photo', 'formats' => json_encode(['jpg']),
            'approved_by' => DB::raw('uploaded_by'), 'approved_at' => DB::raw('updated_at'),
        ]);
    }

    public function down(): void
    {
        // Only approved medicine photos can go back into the old one-photo-per-medicine table.
        DB::table('medicine_images')->where('status', '!=', 'approved')->orWhereNull('medicine_id')->delete();
        // Foreign keys first: MariaDB / MySQL use the (generic_id, status) index for the generic_id key and refuse to drop it while the key exists.
        Schema::table('medicine_images', function (Blueprint $t) {
            $t->dropForeign(['generic_id']);
            $t->dropForeign(['approved_by']);
            $t->dropForeign(['batch_id']);
        });
        Schema::table('medicine_images', function (Blueprint $t) {
            $t->dropIndex('medicine_images_generic_status');
            $t->dropIndex(['status']);
            $t->dropIndex(['perceptual_hash']);
        });
        Schema::table('medicine_images', fn (Blueprint $t) => $t->dropColumn(['generic_id', 'approved_by', 'batch_id', 'status', 'source', 'source_url', 'author', 'licence_code', 'licence_name', 'licence_url', 'attribution_text', 'retrieved_at', 'approved_at', 'perceptual_hash', 'original_path', 'formats', 'confidence', 'match_note', 'match_form', 'match_strength', 'review_note', 'replaced_image_id']));
        Schema::table('medicine_images', fn (Blueprint $t) => $t->unsignedBigInteger('medicine_id')->nullable(false)->change());
        Schema::table('medicine_images', fn (Blueprint $t) => $t->unique('medicine_id'));
        Schema::table('medicine_images', fn (Blueprint $t) => $t->dropIndex('medicine_images_medicine_index'));
        Schema::dropIfExists('image_import_batches');
    }
};
