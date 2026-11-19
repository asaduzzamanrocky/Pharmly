<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cash paid to a supplier or for an expense while a shift is open can reduce that shift's expected cash
        // (only when the setting cash_paid_affects_shift is on at the time of the payment).
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->foreignId('cash_shift_id')->nullable()->after('user_id')->constrained('cash_shifts')->nullOnDelete();
        });
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('cash_shift_id')->nullable()->after('user_id')->constrained('cash_shifts')->nullOnDelete();
        });
        Schema::table('cash_shifts', function (Blueprint $table) {
            // Saved when the shift closes, so a closed shift's summary never changes afterwards.
            $table->decimal('cash_supplier_payments', 12, 2)->default(0);
            $table->decimal('cash_expenses', 12, 2)->default(0);
        });

        // 0 = no credit allowed (or the shop default, see the setting default_credit_limit).
        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('credit_limit', 12, 2)->default(0);
        });

        // Set by `audit:scrub` once personal free text was removed from the row. The row itself is never deleted.
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dateTime('scrubbed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $t) => $t->dropColumn('scrubbed_at'));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('credit_limit'));
        Schema::table('cash_shifts', fn (Blueprint $t) => $t->dropColumn(['cash_supplier_payments', 'cash_expenses']));
        Schema::table('expenses', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cash_shift_id');
        });
        Schema::table('supplier_payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cash_shift_id');
        });
    }
};
