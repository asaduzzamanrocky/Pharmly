<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The saved language of a staff user / online customer ('en' or 'bn'). It decides the language of the texts the API sends. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'store_accounts'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('language', 2)->default('en');
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'store_accounts'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('language');
            });
        }
    }
};
