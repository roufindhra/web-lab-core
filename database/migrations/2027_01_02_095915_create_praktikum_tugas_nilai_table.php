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
        Schema::create('praktikum_tugas_nilai', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('tugas_id')->constrained('praktikum_tugas')->cascadeOnDelete();
            $table->foreignId('mahasiswa_id')->constrained('user_mahasiswa')->cascadeOnDelete();
            $table->jsonb('nilai')->nullable();
            $table->string('status', 20)->nullable();
            $table->text('catatan')->nullable();
            $table->unique(['tugas_id', 'mahasiswa_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('praktikum_tugas_nilai');
    }
};
