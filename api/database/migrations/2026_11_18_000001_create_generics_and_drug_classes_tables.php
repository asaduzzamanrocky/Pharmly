<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drug_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('generics', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->foreignId('drug_class_id')->nullable()->constrained('drug_classes')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generics');
        Schema::dropIfExists('drug_classes');
    }
};
