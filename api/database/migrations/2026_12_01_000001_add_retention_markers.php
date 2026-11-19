<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Set by `privacy:scrub` once the personal text of the row was blanked. The rows themselves are never deleted.
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dateTime('scrubbed_at')->nullable();
        });
        Schema::table('agent_tasks', function (Blueprint $table) {
            $table->dateTime('scrubbed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agent_tasks', fn (Blueprint $t) => $t->dropColumn('scrubbed_at'));
        Schema::table('chat_messages', fn (Blueprint $t) => $t->dropColumn('scrubbed_at'));
    }
};
