<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('audit_logs', 'permis_ubicacio')) return;
        // Estat del permís de ubicació del navegador en aquell moment: granted / denied / prompt (mai coordenades).
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('permis_ubicacio', 10)->nullable()->after('ubicacio');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('audit_logs', 'permis_ubicacio')) {
            Schema::table('audit_logs', fn (Blueprint $t) => $t->dropColumn('permis_ubicacio'));
        }
    }
};
