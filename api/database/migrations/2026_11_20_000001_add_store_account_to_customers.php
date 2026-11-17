<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // Null for customers who only ever bought in the shop (no online account).
            $table->string('password')->nullable();
            $table->timestamp('phone_verified_at')->nullable();   // set by the OTP step, later
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('label', 40)->nullable();               // Home, Office...
            $table->string('recipient_name');
            $table->string('recipient_phone', 20);
            $table->string('address_line');
            $table->string('area', 80);
            $table->string('city', 80);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['password', 'phone_verified_at']);
        });
    }
};
