<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A box cost split over its tablets is rarely a whole number of paisa (100.00 / 30 = 3.3333),
        // so the cost per smallest unit keeps four decimals.
        Schema::table('batches', function (Blueprint $table) {
            $table->decimal('purchase_price', 12, 4)->default(0)->change();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_no', 30)->unique();
            $table->foreignId('supplier_id')->constrained();
            // draft, sent, partially_received, received, cancelled
            $table->string('status', 20)->index();
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->decimal('total', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained();
            $table->string('purchase_unit', 10);                   // unit, strip, box
            $table->unsignedInteger('unit_size');                  // smallest units in one purchase_unit
            $table->unsignedInteger('quantity');                   // in purchase_unit
            $table->unsignedInteger('base_qty');                   // ordered, in smallest units
            $table->decimal('pack_cost', 12, 2);                   // price of one purchase_unit
            $table->decimal('unit_cost', 12, 4);                   // per smallest unit (pack_cost / unit_size)
            $table->decimal('line_total', 12, 2);                  // pack_cost x quantity
            $table->unsignedInteger('received_base_qty')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::table('batches', function (Blueprint $table) {
            $table->decimal('purchase_price', 12, 2)->default(0)->change();
        });
    }
};
