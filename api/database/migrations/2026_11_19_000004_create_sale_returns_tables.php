<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            // Smallest units of this row already returned. Never more than base_qty.
            $table->unsignedInteger('returned_qty')->default(0);
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales');
            $table->foreignId('user_id')->constrained('users');          // the Manager / Admin who took it back
            $table->string('reason')->nullable();
            $table->decimal('refund_total', 12, 2)->default(0);
            $table->timestamps();

            $table->index('sale_id');
        });

        // What came back, row by row, into the batch it was sold from.
        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained('sale_returns')->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained('sale_items');
            $table->foreignId('medicine_id')->constrained('medicines');
            $table->foreignId('batch_id')->constrained('batches');
            $table->unsignedInteger('base_qty');                         // smallest units put back
            $table->decimal('refund_amount', 12, 2);
            $table->timestamps();
        });

        // The money given back, by the method the customer originally paid with.
        Schema::create('sale_return_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained('sale_returns')->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained('payments');
            $table->string('method', 20);                                // cash, card, bkash, nagad
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_return_refunds');
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('returned_qty');
        });
    }
};
