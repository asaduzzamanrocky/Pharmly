<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the prescription reader suggested, kept next to the prescription for the pharmacist.
        // Reading a prescription never verifies it: only a pharmacist does that.
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->json('agent_reading')->nullable();
        });

        // The conversation with a customer on WhatsApp / Messenger (for context and for the audit trail).
        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 12);                            // whatsapp, messenger
            $table->string('sender_id', 60);                          // phone number (WhatsApp) or page-scoped id (Messenger)
            $table->string('direction', 3);                           // in, out
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['channel', 'sender_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->dropColumn('agent_reading');
        });
    }
};
