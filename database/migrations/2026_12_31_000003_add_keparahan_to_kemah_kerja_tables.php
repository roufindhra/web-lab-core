<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kemah_kerja_aturan', function (Blueprint $table) {
            $table->jsonb('tingkat_keparahan')->nullable();
        });

        Schema::table('kemah_kerja_kejadian', function (Blueprint $table) {
            $table->string('keparahan', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('kemah_kerja_kejadian', function (Blueprint $table) {
            $table->dropColumn('keparahan');
        });

        Schema::table('kemah_kerja_aturan', function (Blueprint $table) {
            $table->dropColumn('tingkat_keparahan');
        });
    }
};
