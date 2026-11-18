<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_category_id')->constrained();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);                           // cash, bank, bkash, nagad, card
            $table->date('expense_date');                           // the shop's calendar day (Asia/Dhaka)
            $table->string('note')->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
            $table->index('expense_date');
        });

        // A starting list the owner can change.
        $now = now();
        foreach (['Rent', 'Salaries', 'Electricity and water', 'Transport', 'Repairs and maintenance', 'Marketing', 'Licences and fees', 'Other'] as $name) {
            DB::table('expense_categories')->insert(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }
};
