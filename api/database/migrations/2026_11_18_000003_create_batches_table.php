<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->string('batch_no');
            $table->date('mfg_date')->nullable();
            $table->date('expiry_date');
            // Per smallest unit, same as medicines.selling_price.
            $table->decimal('purchase_price', 12, 2)->default(0);
            // Quantities are in the smallest unit (tablets), never strips or boxes.
            $table->unsignedInteger('qty_received');
            $table->unsignedInteger('qty_available');
            $table->timestamps();

            $table->unique(['medicine_id', 'batch_no']);
            $table->index(['medicine_id', 'expiry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batches');
    }
};
