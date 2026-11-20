<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One real photo per medicine: a random token, the widths that were made, the real size and the alt text in English and Bangla. Files live on the private disk. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicine_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('medicine_id')->unique()->constrained('medicines')->cascadeOnDelete();
            $t->string('token', 32)->unique();                 // random; part of every file name and public address
            $t->json('widths');                                // e.g. [160, 320, 640]
            $t->unsignedSmallInteger('width');                 // size of the largest variant
            $t->unsignedSmallInteger('height');
            $t->string('alt_en', 200)->default('');
            $t->string('alt_bn', 200)->default('');
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_images');
    }
};
