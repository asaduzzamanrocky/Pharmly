<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money paid to a supplier. What is still owed is calculated: deliveries - return credits - payments.
        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);                           // cash, bank, bkash, nagad
            $table->string('reference')->nullable();                // bank slip / transaction id (required unless cash)
            $table->date('paid_date');
            $table->string('note')->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
            $table->index(['supplier_id', 'paid_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
    }
};
