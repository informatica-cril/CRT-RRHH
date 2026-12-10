<?php

use App\Models\WorkLog;
use App\Services\MinutsDinsMarge;
use Illuminate\Database\Migrations\Migration;

/**
 * La 2026_12_07_000002 s'aturava al primer fitxatge que no s'havia de tocar (each() para si el retorn és
 * false) i els següents van quedar preguntant. Es torna a passar la mateixa regla, un per un.
 *
 * El desfer és el down() de la 000002, que torna tots els que porten la traça del marge.
 */
return new class extends Migration
{
    public function up(): void
    {
        $logs = WorkLog::where('status', 'pending')->whereNotNull('end_time')
            ->where('extra_hours_unauthorized', '>', 0)->where('extra_hours_unauthorized', '<=', 0.255)
            ->orderBy('id')->get();

        foreach ($logs as $log) {
            MinutsDinsMarge::aplica($log, 15);
        }
    }

    public function down(): void
    {
        // Res: vegeu el down() de la 2026_12_07_000002.
    }
};
