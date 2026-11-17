<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Stored in one canonical form (see Customer::normalizePhone), so duplicates are caught.
            $table->string('phone', 20)->unique();
            $table->string('address')->nullable();
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('registration_no', 50)->unique();   // BMDC registration number
            $table->string('phone', 20)->nullable();
            $table->string('speciality')->nullable();
            $table->timestamps();
        });

        Schema::table('sales', function (Blueprint $table) {
            // A customer with sales cannot be deleted (restrict), so the history stays intact.
            $table->foreignId('customer_id')->nullable()->constrained('customers');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });
        Schema::dropIfExists('doctors');
        Schema::dropIfExists('customers');
    }
};
