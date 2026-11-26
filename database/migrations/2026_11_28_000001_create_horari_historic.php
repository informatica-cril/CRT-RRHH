<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Horaris anteriors de cada persona: la còpia de l'horari que tenia fins a una data (inclosa).
 * Sense això, en canviar la plantilla els dies passats es calculaven amb l'horari nou.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('horari_historic')) return;
        Schema::create('horari_historic', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('fins');                                  // últim dia en què va valdre
            $table->unsignedBigInteger('work_schedule_id')->nullable(); // només referència: la plantilla es pot esborrar
            $table->string('nom')->nullable();
            $table->json('days');
            $table->json('rotacio')->nullable();
            $table->unsignedBigInteger('creat_per')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'fins']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('horari_historic');
    }
};
