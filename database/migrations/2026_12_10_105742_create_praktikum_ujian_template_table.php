<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('praktikum_ujian_template', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->string('nama');
            $table->string('scope', 20)->default('praktikum');
            $table->foreignId('praktikum_id')->nullable()->constrained('praktikum_nama')->cascadeOnDelete();
            $table->jsonb('komponen');
            $table->jsonb('logika');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('praktikum_ujian_template');
    }
};
