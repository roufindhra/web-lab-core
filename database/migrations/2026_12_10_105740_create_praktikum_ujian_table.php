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
        Schema::create('praktikum_ujian', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('praktikum_id')->constrained('praktikum_nama')->cascadeOnDelete();
            $table->string('nama');
            $table->string('tipe', 20);
            $table->string('plug', 50)->nullable();
            $table->date('tanggal')->nullable();
            $table->string('status', 20)->default('draft');
            $table->jsonb('komponen');
            $table->jsonb('logika');
            $table->index(['praktikum_id', 'plug']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('praktikum_ujian');
    }
};
