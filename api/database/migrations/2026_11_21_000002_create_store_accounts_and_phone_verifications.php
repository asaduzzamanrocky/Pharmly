<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Online store accounts become their own table. Before, a store login was a `customers` row with a
| password, so registering with a phone number that matched a shop customer attached the new login to
| that customer's record without proving who owned the number.
|
| Now: `store_accounts` is separate and starts unverified. `customer_id` links it to the shop customer
| (same phone) only after the phone is verified with a one-time code.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 20)->unique();
            $table->string('password');
            $table->timestamp('phone_verified_at')->nullable();
            // The shop customer with the same phone, set only after the phone is verified.
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->timestamps();
        });

        Schema::create('phone_verifications', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20);
            $table->string('purpose', 10);                     // verify, reset
            $table->string('code_hash', 64);                   // never the code itself
            $table->dateTime('expires_at');   // dateTime, not timestamp: MySQL/MariaDB would silently add ON UPDATE CURRENT_TIMESTAMP
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['phone', 'purpose']);
        });

        Schema::table('customer_addresses', fn (Blueprint $t) => $t->foreignId('store_account_id')->nullable()->constrained('store_accounts')->cascadeOnDelete());
        Schema::table('orders', fn (Blueprint $t) => $t->foreignId('store_account_id')->nullable()->constrained('store_accounts'));
        Schema::table('prescriptions', fn (Blueprint $t) => $t->foreignId('store_account_id')->nullable()->constrained('store_accounts'));

        // Existing online logins move over as UNVERIFIED accounts (nothing proved they own the number),
        // together with their addresses, orders and prescriptions.
        foreach (DB::table('customers')->whereNotNull('password')->get() as $c) {
            $id = DB::table('store_accounts')->insertGetId([
                'name' => $c->name,
                'phone' => $c->phone,
                'password' => $c->password,
                'phone_verified_at' => null,
                'customer_id' => null,
                'created_at' => $c->created_at,
                'updated_at' => $c->updated_at,
            ]);
            DB::table('customer_addresses')->where('customer_id', $c->id)->update(['store_account_id' => $id]);
            DB::table('orders')->where('customer_id', $c->id)->update(['store_account_id' => $id, 'customer_id' => null]);
            DB::table('prescriptions')->where('customer_id', $c->id)->update(['store_account_id' => $id, 'customer_id' => null]);
        }

        // On orders and prescriptions `customer_id` now means "the linked shop customer" and may be empty.
        Schema::table('orders', fn (Blueprint $t) => $t->foreignId('customer_id')->nullable()->change());
        Schema::table('prescriptions', fn (Blueprint $t) => $t->foreignId('customer_id')->nullable()->change());
        Schema::table('customer_addresses', fn (Blueprint $t) => $t->dropConstrainedForeignId('customer_id'));

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['password', 'phone_verified_at']);
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('password')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
        });
        Schema::table('customer_addresses', fn (Blueprint $t) => $t->foreignId('customer_id')->nullable()->constrained());
        Schema::table('prescriptions', fn (Blueprint $t) => $t->dropConstrainedForeignId('store_account_id'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropConstrainedForeignId('store_account_id'));
        Schema::table('customer_addresses', fn (Blueprint $t) => $t->dropConstrainedForeignId('store_account_id'));
        Schema::dropIfExists('phone_verifications');
        Schema::dropIfExists('store_accounts');
    }
};
