<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Avisos de novetats que RRHH publica des de l'app. No s'esborren: es retiren. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('novetats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('per', 20); // tothom | gestio | treballador
            $table->text('text');      // cada línia és un punt de l'avís
            $table->timestamp('retirada_at')->nullable();
            $table->timestamps();

            $table->index(['retirada_at', 'per']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('novetats');
    }
};
