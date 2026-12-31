<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_mahasiswa', function (Blueprint $table) {
            $table->jsonb('pengampu_kemah_kerja')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_mahasiswa', function (Blueprint $table) {
            $table->dropColumn('pengampu_kemah_kerja');
        });
    }
};
