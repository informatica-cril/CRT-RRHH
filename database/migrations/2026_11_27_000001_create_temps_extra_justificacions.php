<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Justificació del temps fet fora d'horari: la demana l'app en fitxar la sortida. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('temps_extra_justificacions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('work_log_id')->unique();
            $table->unsignedBigInteger('user_id')->index();
            // Foto del que hi havia en fitxar la sortida (si després es corregeix l'hora, no es reescriu).
            $table->unsignedInteger('minuts');
            $table->unsignedInteger('minuts_abans')->default(0);
            $table->unsignedInteger('minuts_despres')->default(0);
            $table->boolean('sense_horari')->default(false);
            $table->string('horari_previst', 120)->nullable();
            $table->string('hora_fi_prevista', 5)->nullable();
            // Neix amb el missatge automàtic «Excés de jornada»; si la persona ho explica, el substitueix.
            $table->boolean('automatica')->default(true);
            // El que declara la persona; enviada_at és null mentre no ho envia ni tanca la finestra.
            $table->string('hora_fi_declarada', 5)->nullable();
            $table->string('motiu', 30)->nullable();
            $table->text('explicacio')->nullable();
            $table->string('hora_fi_real', 5)->nullable();
            $table->timestamp('enviada_at')->nullable();
            $table->timestamps();

            $table->foreign('work_log_id')->references('id')->on('work_logs')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('temps_extra_justificacions');
    }
};
