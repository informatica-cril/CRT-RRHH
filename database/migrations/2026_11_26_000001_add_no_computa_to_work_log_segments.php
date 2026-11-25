<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Temps de més denegat per RRHH: el tram no compta encara que s'aprovi el fitxatge.
        Schema::table('work_log_segments', function (Blueprint $table) {
            $table->boolean('no_computa')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('work_log_segments', function (Blueprint $table) {
            $table->dropColumn('no_computa');
        });
    }
};
