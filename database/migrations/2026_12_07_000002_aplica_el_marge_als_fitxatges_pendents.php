<?php

use App\Models\WorkLog;
use App\Services\MinutsDinsMarge;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pendents d'abans de la regla dels minuts del marge (RRHH, 07-12-2026): continuaven preguntant per 2 o 3
 * minuts perquè estan per revisar per una altra cosa (zona, horari) i la regla només s'aplica en fitxar.
 * Se'ls aplica la mateixa regla; el fitxatge continua pendent del que li quedi per revisar.
 *
 * Només dades, amb traça a work_log_modifications. down() torna els minuts i la pregunta; si un tram es va
 * partir queda partit (el total és el mateix).
 */
return new class extends Migration
{
    public function up(): void
    {
        WorkLog::where('status', 'pending')->whereNotNull('end_time')
            ->where('extra_hours_unauthorized', '>', 0)->where('extra_hours_unauthorized', '<=', 0.255)
            ->orderBy('id')->get()
            ->each(fn (WorkLog $log) => MinutsDinsMarge::aplica($log, 15));
    }

    public function down(): void
    {
        $traces = DB::table('work_log_modifications')->where('comment', 'like', MinutsDinsMarge::MARCA . '%min de més dins del marge%')->get();
        foreach ($traces as $m) {
            $abans = json_decode((string) $m->old_values, true) ?: [];
            $log = WorkLog::find($m->work_log_id);
            if (! $log || $log->status !== 'pending' || ! $abans) continue;
            $log->forceFill($abans + ['motiu_denegacio' => null])->saveQuietly();
            $log->segments()->where('no_computa', true)->update(['no_computa' => false]);
            DB::table('work_log_modifications')->where('id', $m->id)->delete();
        }
    }
};
