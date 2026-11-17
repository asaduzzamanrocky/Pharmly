<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Normalised (trimmed, lower-case) reference for card / bKash / Nagad payments only.
            // Cash receipts may repeat, so cash rows keep this NULL (NULLs never collide in a unique index).
            $table->string('reference_key', 100)->nullable();
        });

        DB::table('payments')->where('method', '!=', 'cash')->whereNotNull('reference')
            ->orderBy('id')->each(function ($payment) {
                DB::table('payments')->where('id', $payment->id)
                    ->update(['reference_key' => mb_strtolower(trim($payment->reference))]);
            });

        Schema::table('payments', function (Blueprint $table) {
            $table->unique(['method', 'reference_key']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['method', 'reference_key']);
            $table->dropColumn('reference_key');
        });
    }
};
