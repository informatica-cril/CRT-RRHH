<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Urgència de les incidències (urgent | normal | baixa), per ordenar el taulell de qui les gestiona.
 * Només afegeix una columna: les existents queden com «normal» i el treballador no la veu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('incidencies', 'urgencia')) {
            Schema::table('incidencies', fn (Blueprint $t) => $t->string('urgencia', 10)->default('normal')->after('estat_gestio'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('incidencies', 'urgencia')) {
            Schema::table('incidencies', fn (Blueprint $t) => $t->dropColumn('urgencia'));
        }
    }
};
