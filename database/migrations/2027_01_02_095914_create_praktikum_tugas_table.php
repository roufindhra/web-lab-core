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
        Schema::create('praktikum_tugas', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('praktikum_id')->constrained('praktikum_nama')->cascadeOnDelete();
            $table->foreignId('pertemuan_id')->nullable()->constrained('praktikum_pertemuan')->nullOnDelete();
            $table->string('nama');
            $table->text('deskripsi')->nullable();
            $table->string('jenis', 30)->default('laporan_praktikum');
            $table->string('cakupan', 20)->default('individu');
            $table->string('plug', 50)->nullable();
            $table->date('tanggal')->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('mode_penilaian', 20)->default('nilai');
            $table->jsonb('parameter')->nullable();
            $table->index(['praktikum_id', 'pertemuan_id']);
            $table->index(['praktikum_id', 'plug']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('praktikum_tugas');
    }
};
