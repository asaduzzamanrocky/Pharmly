<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stock sent back to a supplier from one batch (damaged, expired, wrong item...). Only ever added.
        Schema::create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_no', 30)->unique();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('batch_id')->constrained();
            $table->foreignId('medicine_id')->constrained();
            $table->unsignedInteger('base_qty');                    // smallest units taken out of the batch
            $table->decimal('unit_cost', 12, 4);                    // the batch's cost per smallest unit
            $table->decimal('credit_amount', 12, 2);                // what the supplier credits us (reduces what we owe)
            $table->string('reason');
            $table->foreignId('user_id')->constrained('users');
            $table->dateTime('returned_at');   // dateTime, not timestamp: MySQL/MariaDB would silently add ON UPDATE CURRENT_TIMESTAMP
            $table->timestamps();
            $table->index(['supplier_id', 'returned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_returns');
    }
};
