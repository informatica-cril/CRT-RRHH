<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('audit_logs', 'ubicacio')) return;
        // Si el fitxatge va arribar amb ubicació (true) o sense (false); null en la resta d'accions.
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->boolean('ubicacio')->nullable()->after('user_agent');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('audit_logs', 'ubicacio')) {
            Schema::table('audit_logs', fn (Blueprint $t) => $t->dropColumn('ubicacio'));
        }
    }
};
