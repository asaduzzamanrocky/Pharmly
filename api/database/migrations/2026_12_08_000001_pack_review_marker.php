<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            // Set by a catalogue import when the pack size in the file may be wrong: maybe_box (one pack of 50 or more: it may be a box of
            // strips) or pack_gap (pack sizes that do not fit a strip and box). Cleared by the pack-size tool; then pack_reviewed_at is set
            // and a later import never flags that medicine again.
            $table->string('pack_review', 12)->nullable()->index();
            $table->dateTime('pack_reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('medicines', fn (Blueprint $t) => $t->dropColumn(['pack_review', 'pack_reviewed_at']));
    }
};
