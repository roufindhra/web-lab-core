<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kemah_kerja', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->string('nama');
            $table->string('slug')->unique();
            $table->integer('angkatan');
            $table->string('desa');
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->string('status', 20)->default('draft');
            $table->text('deskripsi')->nullable();

            $table->index(['angkatan', 'status']);
        });

        Schema::create('kemah_kerja_kelompok', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('kegiatan_id')->constrained('kemah_kerja')->cascadeOnDelete();
            $table->string('nama');
            $table->string('area')->nullable();
            $table->foreignId('ketua_id')->nullable()->constrained('user_mahasiswa')->nullOnDelete();

            $table->unique(['kegiatan_id', 'nama']);
        });

        Schema::create('kemah_kerja_peserta', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('kegiatan_id')->constrained('kemah_kerja')->cascadeOnDelete();
            $table->foreignId('mahasiswa_id')->constrained('user_mahasiswa')->cascadeOnDelete();
            $table->foreignId('kelompok_id')->nullable()->constrained('kemah_kerja_kelompok')->nullOnDelete();

            $table->unique(['kegiatan_id', 'mahasiswa_id']);
            $table->index('kelompok_id');
        });

        Schema::create('kemah_kerja_aturan', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('kegiatan_id')->constrained('kemah_kerja')->cascadeOnDelete();
            $table->string('kode', 20);
            $table->string('sesi', 20);
            $table->string('nama');
            $table->decimal('bobot', 5, 2);
            $table->text('deskripsi')->nullable();

            $table->unique(['kegiatan_id', 'kode']);
            $table->index(['kegiatan_id', 'sesi']);
        });

        Schema::create('kemah_kerja_kejadian', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('kegiatan_id')->constrained('kemah_kerja')->cascadeOnDelete();
            $table->unsignedSmallInteger('hari_ke');
            $table->string('sesi', 20);
            $table->foreignId('aturan_id')->constrained('kemah_kerja_aturan')->cascadeOnDelete();
            $table->foreignId('kelompok_id')->nullable()->constrained('kemah_kerja_kelompok')->cascadeOnDelete();
            $table->string('alokasi', 20)->default('rata');
            $table->jsonb('bobot_anggota')->nullable();
            $table->text('catatan')->nullable();

            $table->index(['kegiatan_id', 'hari_ke', 'sesi']);
            $table->index('aturan_id');
            $table->index('kelompok_id');
        });

        Schema::create('kemah_kerja_alokasi_harian', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('kegiatan_id')->constrained('kemah_kerja')->cascadeOnDelete();
            $table->unsignedSmallInteger('hari_ke');
            $table->foreignId('kelompok_id')->constrained('kemah_kerja_kelompok')->cascadeOnDelete();
            $table->string('alokasi', 20)->default('rata');
            $table->jsonb('bobot_anggota')->nullable();

            $table->unique(['kegiatan_id', 'hari_ke', 'kelompok_id'], 'kemah_kerja_alokasi_harian_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kemah_kerja_alokasi_harian');
        Schema::dropIfExists('kemah_kerja_kejadian');
        Schema::dropIfExists('kemah_kerja_aturan');
        Schema::dropIfExists('kemah_kerja_peserta');
        Schema::dropIfExists('kemah_kerja_kelompok');
        Schema::dropIfExists('kemah_kerja');
    }
};
