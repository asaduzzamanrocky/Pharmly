<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drug-reference texts (a "monograph") per GENERIC, shared by every brand of that generic. Each section holds English and Bangla text. A monograph is
 * a draft until a Pharmacist or an Admin marks it reviewed; any later edit makes it a draft again. The storefront shows description sections only
 * for reviewed monographs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generic_monographs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('generic_id')->unique()->constrained('generics')->cascadeOnDelete();
            $t->json('sections');                                  // {overview: {en, bn}, indications: {...}, ...} cleaned HTML
            $t->string('source', 60)->nullable();                  // e.g. openFDA, manual
            $t->string('source_url', 500)->nullable();
            $t->timestamp('retrieved_at')->nullable();
            $t->text('licence_note')->nullable();
            $t->text('notice')->nullable();                        // shown with the text, e.g. "drafted from US FDA labels, may differ in Bangladesh"
            $t->string('status', 10)->default('draft')->index();   // draft | reviewed
            $t->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('edited_at')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
        });

        // A combination generic ("A + B + C") is linked to the generic of each component, so their monographs can be shown too.
        Schema::create('generic_components', function (Blueprint $t) {
            $t->id();
            $t->foreignId('generic_id')->constrained('generics')->cascadeOnDelete();
            $t->foreignId('component_id')->constrained('generics')->cascadeOnDelete();
            $t->unique(['generic_id', 'component_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generic_components');
        Schema::dropIfExists('generic_monographs');
    }
};
