<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A customer's wish for a medicine the shop does not have. It never reserves stock and never takes payment.
        Schema::create('medicine_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->nullable()->constrained()->nullOnDelete();
            $table->string('free_name')->nullable();                 // when the medicine is not in the catalogue
            $table->string('strength', 100)->nullable();
            $table->string('dosage_form', 100)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->foreignId('store_account_id')->constrained('store_accounts')->cascadeOnDelete();
            $table->string('phone', 20);                             // the verified phone of the account at request time
            $table->string('customer_name');
            $table->text('note')->nullable();                        // the customer's note (personal text)
            $table->string('status', 20)->default('new');            // new, contacted, available, cancelled, fulfilled
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('staff_note')->nullable();
            $table->dateTime('contacted_at')->nullable();
            $table->dateTime('available_at')->nullable();
            $table->dateTime('notified_at')->nullable();             // the "it is available" SMS
            $table->dateTime('fulfilled_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['medicine_id', 'status']);
            $table->index(['phone', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_requests');
    }
};
