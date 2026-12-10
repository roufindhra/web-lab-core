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
        Schema::table('praktikum_ekspor_kampus', function (Blueprint $table) {
            $table->string('mode', 20)->default('komponen');
            $table->jsonb('mapping')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('praktikum_ekspor_kampus', function (Blueprint $table) {
            $table->dropColumn(['mode', 'mapping']);
        });
    }
};
