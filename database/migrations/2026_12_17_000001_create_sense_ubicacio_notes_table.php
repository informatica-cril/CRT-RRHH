<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sense_ubicacio_notes')) return;
        // Seguiment intern de RRHH/Admin sobre un fitxatge sense ubicació: qui ho ha mirat, com i què ha trobat.
        Schema::create('sense_ubicacio_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('work_log_id')->index();
            $table->unsignedBigInteger('autor_id')->nullable()->index();
            $table->string('tipus', 20)->default('altre'); // trucada | missatge | presencial | altre
            $table->string('causa', 20)->nullable();       // apagada | error | denegat | altre (el que s'ha comprovat)
            $table->text('nota');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sense_ubicacio_notes');
    }
};
