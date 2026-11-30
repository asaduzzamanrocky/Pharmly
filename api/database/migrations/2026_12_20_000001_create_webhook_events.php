<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Provider webhooks that passed their check, kept so that a repeated (replayed) message is never processed twice. No personal data. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 20);
            $t->string('event_id', 120);
            $t->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $t->string('outcome', 40)->default('received');
            $t->string('summary', 300)->default('');
            $t->timestamps();
            $t->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
