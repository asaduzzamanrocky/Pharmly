<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // After the retention scrub a closed request no longer points to the customer's store account.
        Schema::table('medicine_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('store_account_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Rows whose link was removed cannot go back to NOT NULL: leave the column as it is.
    }
};
