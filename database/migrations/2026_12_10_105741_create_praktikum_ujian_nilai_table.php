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
        Schema::create('praktikum_ujian_nilai', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('ujian_id')->constrained('praktikum_ujian')->cascadeOnDelete();
            $table->string('entitas_key', 191);
            $table->jsonb('nilai');
            $table->unique(['ujian_id', 'entitas_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('praktikum_ujian_nilai');
    }
};
