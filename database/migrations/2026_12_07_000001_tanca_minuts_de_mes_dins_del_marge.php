<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fitxatges ja aprovats que encara preguntaven per 15 minuts de més o menys (RRHH, 07-12-2026): es tanca
 * la pregunta. Les hores que ja comptaven no canvien (no es toca cap tram ni cap hora treballada).
 *
 * No es toquen els que la persona ha justificat ni els que tenen una petició d'hores d'aquell dia.
 * Només dades. Cada canvi queda a work_log_modifications amb els valors anteriors i down() els hi torna.
 */
return new class extends Migration
{
    private const MARCA = 'Marge: tancats el 07-12-2026 els minuts de més pendents d\'un fitxatge ja aprovat';

    public function up(): void
    {
        $logs = DB::table('work_logs')
            ->where('status', 'approved')
            ->where('extra_hours_unauthorized', '>', 0)
            ->where('extra_hours_unauthorized', '<=', 0.255)   // 15 minuts
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('temps_extra_justificacions')
                ->whereColumn('temps_extra_justificacions.work_log_id', 'work_logs.id')
                ->where('temps_extra_justificacions.automatica', false))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('overtime_requests')
                ->whereColumn('overtime_requests.user_id', 'work_logs.user_id')
                ->where('overtime_requests.status', 'pending')
                ->whereColumn('overtime_requests.period_from', '<=', 'work_logs.date')
                ->whereColumn('overtime_requests.period_to', '>=', 'work_logs.date'))
            ->get(['id', 'user_id', 'extra_hours_unauthorized', 'hour_status']);

        $ara = now();
        foreach ($logs as $l) {
            $nou = ['extra_hours_unauthorized' => 0, 'hour_status' => $l->hour_status === 'extra' ? 'ok' : $l->hour_status];
            DB::table('work_logs')->where('id', $l->id)->update($nou + ['updated_at' => $ara]);
            DB::table('work_log_modifications')->insert([
                'work_log_id' => $l->id, 'user_id' => $l->user_id, 'action' => 'modified',
                'old_values' => json_encode(['extra_hours_unauthorized' => $l->extra_hours_unauthorized, 'hour_status' => $l->hour_status]),
                'new_values' => json_encode($nou),
                'comment' => self::MARCA, 'created_at' => $ara, 'updated_at' => $ara,
            ]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('work_log_modifications')->where('comment', self::MARCA)->get() as $m) {
            $abans = json_decode((string) $m->old_values, true) ?: [];
            if ($abans) {
                DB::table('work_logs')->where('id', $m->work_log_id)->update($abans);
            }
            DB::table('work_log_modifications')->where('id', $m->id)->delete();
        }
    }
};
