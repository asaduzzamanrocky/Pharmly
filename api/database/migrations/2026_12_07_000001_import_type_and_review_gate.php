<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->string('import_type', 40)->nullable();            // the file's own "type" (e.g. allopathic / herbal), kept with import_ref
            // Set by a catalogue import. While no OFFICIAL controlled list is loaded, such a medicine is hidden from the online store.
            $table->boolean('imported_unreviewed')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('medicines', fn (Blueprint $t) => $t->dropColumn(['import_type', 'imported_unreviewed']));
    }
};
