<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            // Equals user_id while the shift is open and NULL once it is closed. The unique index
            // then means "at most one open shift per user" (NULLs never collide), even under races.
            $table->unsignedBigInteger('open_user_id')->nullable()->unique();
            $table->string('status', 10)->default('open');           // open | closed
            $table->dateTime('opened_at');   // dateTime, not timestamp: MySQL/MariaDB would silently add ON UPDATE CURRENT_TIMESTAMP
            $table->timestamp('closed_at')->nullable();
            $table->decimal('opening_cash', 12, 2);

            // Filled in when the shift is closed: what the system expected, what was counted.
            $table->decimal('expected_cash', 12, 2)->nullable();      // opening + cash sales - cash refunds
            $table->decimal('expected_card', 12, 2)->nullable();
            $table->decimal('expected_bkash', 12, 2)->nullable();
            $table->decimal('expected_nagad', 12, 2)->nullable();
            $table->decimal('cash_refunds', 12, 2)->nullable();
            $table->decimal('counted_cash', 12, 2)->nullable();
            $table->decimal('difference', 12, 2)->nullable();         // counted - expected (negative = short)
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index('opened_at');
        });

        Schema::table('sales', function (Blueprint $table) {
            // Restrict: a shift that has sales cannot be deleted.
            $table->foreignId('cash_shift_id')->nullable()->constrained('cash_shifts');
        });

        Schema::table('sale_returns', function (Blueprint $table) {
            // The shift whose till a cash refund was paid from.
            $table->foreignId('cash_shift_id')->nullable()->constrained('cash_shifts');
        });
    }

    public function down(): void
    {
        Schema::table('sale_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cash_shift_id');
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cash_shift_id');
        });
        Schema::dropIfExists('cash_shifts');
    }
};
