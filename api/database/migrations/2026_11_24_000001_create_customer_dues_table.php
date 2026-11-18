<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Customer credit (baki khata). Rows are only ever added. The balance is calculated:
        // charges (sold on account) - payments received - credits (goods returned from a sale on account).
        Schema::create('customer_dues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('sale_id')->nullable()->constrained();
            $table->string('type', 10);                              // charge, payment, credit
            $table->decimal('amount', 12, 2);                        // always positive
            $table->string('method', 20)->nullable();                // payments: cash, card, bkash, nagad
            $table->string('reference')->nullable();
            $table->string('reference_key')->nullable();             // normalised reference, to catch a reused transaction ID
            $table->string('note')->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('cash_shift_id')->nullable()->constrained('cash_shifts');
            $table->timestamps();
            $table->index(['customer_id', 'created_at']);
            $table->index(['method', 'reference_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_dues');
    }
};
