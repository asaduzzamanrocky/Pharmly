<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_no', 30)->unique();
            $table->foreignId('customer_id')->constrained();
            // pending, on_hold, confirmed, packed, shipped, delivered, cancelled
            $table->string('status', 20)->index();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('delivery_fee', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->string('payment_method', 20);                    // cod, bkash, nagad, sslcommerz
            $table->string('payment_status', 20)->default('unpaid'); // unpaid, paid, failed
            $table->string('payment_reference')->nullable();
            $table->string('delivery_option', 20);                   // delivery, pickup
            $table->string('ship_name')->nullable();
            $table->string('ship_phone', 20)->nullable();
            $table->string('ship_address')->nullable();
            $table->string('ship_area', 80)->nullable();
            $table->string('ship_city', 80)->nullable();
            $table->text('note')->nullable();
            $table->boolean('requires_prescription')->default(false);
            $table->foreignId('confirmed_by')->nullable()->constrained('users');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('packed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
        });

        // One row per cart line. Batches are picked (FEFO) only when staff confirm the order.
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained();
            $table->string('medicine_name');                         // as it was when ordered
            $table->string('sale_unit', 10);                         // unit, strip, box
            $table->unsignedInteger('unit_size');                    // smallest units in one sale_unit
            $table->unsignedInteger('quantity');                     // in sale_unit
            $table->unsignedInteger('base_qty');                     // in smallest units
            $table->decimal('unit_price', 12, 2);                    // per smallest unit
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2);                    // before tax
            $table->boolean('requires_prescription')->default(false);
            $table->timestamps();
        });

        // The batches stock was taken from when the order was confirmed.
        Schema::create('order_item_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained();
            $table->unsignedInteger('base_qty');
            $table->timestamps();
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('courier', 20);                           // manual, pathao, steadfast, redx
            $table->string('tracking_no')->nullable();
            $table->string('consignment_id')->nullable();
            $table->string('status', 20)->default('pending');        // pending, booked, in_transit, delivered, failed
            $table->decimal('fee', 12, 2)->default(0);
            $table->json('payload')->nullable();                     // what the courier answered
            $table->timestamp('booked_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('prescriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('image_path');                            // on the private disk
            $table->string('original_name')->nullable();
            $table->string('mime', 60);
            $table->string('doctor_name')->nullable();
            $table->date('issued_date')->nullable();
            $table->string('status', 20)->default('pending');        // pending, verified, rejected
            $table->foreignId('verified_by')->nullable()->constrained('users');
            $table->timestamp('verified_at')->nullable();
            $table->string('reject_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('prescription_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('action', 20);                            // view, verify, reject
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_access_logs');
        Schema::dropIfExists('prescriptions');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('order_item_allocations');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
