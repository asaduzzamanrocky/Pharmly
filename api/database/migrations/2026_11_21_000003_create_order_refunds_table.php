<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A payment reversal: money handed back to the customer for an online order that was paid and
        // then cancelled. Rows are only ever added.
        Schema::create('order_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained();   // one refund per order (the whole amount)
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);                              // bkash, nagad, card, bank, cash
            $table->string('reference')->nullable();                   // transaction id of the refund
            $table->string('note')->nullable();
            $table->foreignId('user_id')->constrained();               // who paid it back
            $table->dateTime('refunded_at');   // dateTime, not timestamp: MySQL/MariaDB would silently add ON UPDATE CURRENT_TIMESTAMP
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_refunds');
    }
};
