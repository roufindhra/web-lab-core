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
        Schema::table('praktikum_tugas', function (Blueprint $table) {
            $table->boolean('pakai_bobot_kontribusi')->default(false);
        });

        Schema::create('praktikum_tugas_kontribusi', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->foreignId('tugas_id')->constrained('praktikum_tugas')->cascadeOnDelete();
            $table->foreignId('mahasiswa_id')->constrained('user_mahasiswa')->cascadeOnDelete();
            $table->decimal('bobot', 5, 2)->default(100);
            $table->unique(['tugas_id', 'mahasiswa_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('praktikum_tugas_kontribusi');

        Schema::table('praktikum_tugas', function (Blueprint $table) {
            $table->dropColumn('pakai_bobot_kontribusi');
        });
    }
};
