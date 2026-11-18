<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tables whose rows belong to one branch. */
    private const TABLES = ['users', 'batches', 'stock_movements', 'sales', 'cash_shifts', 'orders', 'goods_receipts', 'supplier_returns'];

    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 10)->unique();
            $table->string('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_main')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Everything that exists today belongs to the first branch.
        $main = DB::table('branches')->insertGetId(['name' => 'Main Branch', 'code' => 'MAIN', 'is_main' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('branch_id')->nullable()->constrained('branches');
            });
            DB::table($table)->update(['branch_id' => $main]);
        }

        // The same batch number may exist in two branches (a transfer carries it over), but only once per branch.
        Schema::table('batches', function (Blueprint $table) {
            $table->dropUnique(['medicine_id', 'batch_no']);
            $table->unique(['medicine_id', 'branch_id', 'batch_no']);
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_no', 30)->unique();
            $table->foreignId('from_branch_id')->constrained('branches');
            $table->foreignId('to_branch_id')->constrained('branches');
            $table->string('status', 12)->default('pending')->index();   // pending, completed, rejected
            $table->string('note')->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained('batches');          // the batch it leaves
            $table->foreignId('medicine_id')->constrained();
            $table->unsignedInteger('base_qty');                            // smallest units
            $table->foreignId('destination_batch_id')->nullable()->constrained('batches');   // set when completed
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::table('batches', function (Blueprint $table) {
            $table->dropUnique(['medicine_id', 'branch_id', 'batch_no']);
            $table->unique(['medicine_id', 'batch_no']);
        });
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('branch_id'));
        }
        Schema::dropIfExists('branches');
    }
};
