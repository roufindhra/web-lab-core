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
        Schema::create('praktikum_ekspor_kampus', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('praktikum_id')->unique()->constrained('praktikum_nama')->cascadeOnDelete();
            $table->jsonb('bobot');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('praktikum_ekspor_kampus');
    }
};
