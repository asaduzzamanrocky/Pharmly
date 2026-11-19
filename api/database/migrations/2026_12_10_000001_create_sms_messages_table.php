<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per SMS the real driver was asked to send: its status, its cost in parts and the provider's reference. It holds NO message text and NO
 * full phone number (only a masked label and a keyed hash), so it is not personal data in itself and can be kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_messages', function (Blueprint $t) {
            $t->id();
            $t->uuid('reference')->unique();                 // our id, sent to the provider when it accepts one
            $t->string('phone_masked', 24);                  // 01712*****78
            $t->string('phone_hash', 64)->index();           // keyed hash, to find "messages to this number" without storing it
            $t->string('encoding', 10);                      // GSM-7 | Unicode
            $t->unsignedSmallInteger('characters');
            $t->unsignedSmallInteger('segments');            // what the provider will charge for
            $t->string('status', 16)->default('queued')->index();   // queued | sent | delivered | undelivered | failed
            $t->string('gateway', 40)->nullable();
            $t->string('provider_message_id', 120)->nullable()->index();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->string('last_error', 255)->nullable();       // masked: never a code, a number or a key
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
    }
};
