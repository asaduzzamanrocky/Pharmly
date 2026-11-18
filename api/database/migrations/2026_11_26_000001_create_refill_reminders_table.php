<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reminders are strictly opt-in: nothing is ever sent unless the customer switched them on.
        Schema::table('store_accounts', function (Blueprint $table) {
            $table->boolean('reminders_opt_in')->default(false);
            $table->timestamp('reminders_opt_in_at')->nullable();
        });

        Schema::create('refill_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_account_id')->constrained('store_accounts')->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained();
            $table->unsignedSmallInteger('interval_days');            // remind every N days
            $table->date('next_due_date');                            // the shop's calendar day
            $table->timestamp('last_sent_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['store_account_id', 'medicine_id']);
            $table->index(['active', 'next_due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refill_reminders');
        Schema::table('store_accounts', function (Blueprint $table) {
            $table->dropColumn(['reminders_opt_in', 'reminders_opt_in_at']);
        });
    }
};
