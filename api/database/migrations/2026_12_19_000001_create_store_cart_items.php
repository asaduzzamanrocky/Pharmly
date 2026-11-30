<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The cart a signed-in online customer keeps between devices: a list only (no prices, nothing reserved). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_cart_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_account_id')->constrained('store_accounts')->cascadeOnDelete();
            $t->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $t->string('sale_unit', 10);
            $t->unsignedSmallInteger('quantity');
            $t->timestamps();
            $t->unique(['store_account_id', 'medicine_id', 'sale_unit'], 'store_cart_items_line');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_cart_items');
    }
};
