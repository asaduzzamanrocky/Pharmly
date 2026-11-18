<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A delivery from a supplier (a purchase), with or without a purchase order.
        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('grn_no', 30)->unique();
            $table->foreignId('purchase_order_id')->nullable()->constrained();
            $table->foreignId('supplier_id')->constrained();
            $table->date('received_date');
            $table->string('supplier_invoice_no', 60)->nullable();
            $table->decimal('total', 12, 2)->default(0);           // what is owed to the supplier for this delivery
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['supplier_id', 'received_date']);
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items');
            $table->foreignId('medicine_id')->constrained();
            $table->foreignId('batch_id')->constrained();           // the batch this delivery created
            $table->unsignedInteger('base_qty');                    // received, in smallest units
            $table->decimal('unit_cost', 12, 4);                    // per smallest unit
            $table->decimal('line_total', 12, 2);                   // the pack cost x packs received
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
    }
};
