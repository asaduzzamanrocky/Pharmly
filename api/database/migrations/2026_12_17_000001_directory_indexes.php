<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the public Medicine directory (22,000+ rows): A to Z letter lists and name-prefix search walk the (is_active, imported_unreviewed,
 * name) index, the filters use dosage_form and brand / generic (already indexed), generic-name search uses generic_name. Indexes only: no data changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $t) {
            $t->index(['is_active', 'imported_unreviewed', 'name'], 'medicines_directory_index');
            $t->index('dosage_form', 'medicines_dosage_form_index');
            $t->index('generic_name', 'medicines_generic_name_index');
        });
    }

    public function down(): void
    {
        Schema::table('medicines', function (Blueprint $t) {
            $t->dropIndex('medicines_directory_index');
            $t->dropIndex('medicines_dosage_form_index');
            $t->dropIndex('medicines_generic_name_index');
        });
    }
};
