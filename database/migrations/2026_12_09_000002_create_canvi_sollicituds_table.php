<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Propostes de canvi de zona o d'horari que fa una persona de domiciliària des de la seva app.
 * RRHH o el Superior les accepten (i el canvi s'aplica sol) o les rebutgen (tot continua igual).
 * Només crea una taula nova: no toca res del que ja hi ha.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('canvi_sollicituds')) return;
        Schema::create('canvi_sollicituds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('tipus', 10);                       // zona | horari
            $t->json('proposta');                          // zona: {postal_codes|municipalities}; horari: {work_schedule_id}
            $t->json('abans')->nullable();                 // com era en enviar-ho (per al registre i per a qui ho revisa)
            $t->text('motiu');
            $t->date('data_efecte')->nullable();           // zona: des de quan; horari: s'aplica en acceptar-la
            $t->string('estat', 12)->default('pendent');   // pendent | acceptada | rebutjada | cancel·lada
            $t->foreignId('resolta_per')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('resolta_at')->nullable();
            $t->text('resposta')->nullable();              // motiu del rebuig o nota en acceptar
            $t->timestamp('vist_treballador_at')->nullable();
            $t->timestamps();
            $t->index(['estat', 'tipus']);
            $t->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canvi_sollicituds');
    }
};
