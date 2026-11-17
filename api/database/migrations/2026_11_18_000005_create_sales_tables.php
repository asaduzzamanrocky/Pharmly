<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no')->nullable()->unique();
            $table->foreignId('user_id')->constrained('users');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->decimal('change_given', 12, 2)->default(0);
            $table->string('status', 20)->default('completed');
            $table->timestamps();
        });

        // One row per batch a line was taken from (FEFO can split a line across batches).
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('medicine_id')->constrained('medicines');
            $table->foreignId('batch_id')->constrained('batches');
            $table->string('sale_unit', 10);          // unit | strip | box
            $table->unsignedInteger('unit_size');     // smallest units in one sale_unit
            $table->unsignedInteger('base_qty');      // smallest units taken from this batch
            $table->decimal('unit_price', 12, 2);     // per smallest unit
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2);     // base_qty * unit_price (before tax)
            $table->timestamps();

            $table->index(['sale_id', 'line_no']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->string('method', 20);             // cash, card, bkash, nagad
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
