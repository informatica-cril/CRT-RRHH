<?php

namespace App\Services;

use App\Models\OvertimeRequest;
use App\Models\SaldoMinutsApunt;
use App\Models\WorkLog;
use Illuminate\Support\Facades\DB;

/**
 * Els minuts de més que caben dins del marge de l'aprovació automàtica (15) no es pregunten a RRHH: no
 * compten, que és el que RRHH acabava fent un per un (RRHH, 07-12-2026). El fitxatge real no es toca i
 * queda traçat; RRHH ho pot desfer aprovant aquell tram des del detall.
 *
 * No s'aplica si s'ha demanat el motiu del temps de més (TempsExtra), si hi ha una petició d'hores d'aquell dia
 * o si ja té hores autoritzades: llavors decideix RRHH, com sempre.
 */
final class MinutsDinsMarge
{
    /** Principi del comentari a l'historial: no és cap incidència ni un canvi fet a mà. */
    public const MARCA = 'Marge: ';

    public static function motiuPersona(int $marge): string
    {
        return "Dins del marge de {$marge} minuts: no compta com a temps de més.";
    }

    public static function aplica(WorkLog $log, int $marge): bool
    {
        $hores = (float) $log->extra_hours_unauthorized;
        $minuts = (int) round($hores * 60);
        if ($log->status !== 'pending' || ! $log->getRawOriginal('end_time')) return false;
        if ($minuts <= 0 || $hores * 60 > $marge + 0.5) return false;
        if ($log->authorized_extra_code || (float) $log->extra_hours_authorized > 0) return false;
        // Si se n'ha demanat el motiu (més de 15 min), ho decideix RRHH encara que no s'hagi respost.
        if ($log->justificacioExtra()->exists()) return false;
        $dia = substr((string) $log->getRawOriginal('date'), 0, 10);
        if (OvertimeRequest::where('user_id', $log->user_id)->where('status', 'pending')
            ->whereDate('period_from', '<=', $dia)->whereDate('period_to', '>=', $dia)->exists()) {
            return false;
        }

        DB::transaction(function () use ($log, $hores, $minuts, $marge) {
            $log->forceFill([
                'extra_hours_unauthorized' => 0,
                'hour_status' => $log->hour_status === 'extra' ? 'ok' : $log->hour_status,
                'motiu_denegacio' => self::motiuPersona($marge),
            ])->saveQuietly();
            // El saldo de minuts recorda el valor d'«abans»: sense això, un recàlcul tornaria a posar les hores.
            SaldoMinutsApunt::where('work_log_id', $log->id)->update(['extra_abans' => 0, 'extra_despres' => 0]);
            HoresDenegades::aplica($log, $minuts, null);
            DB::table('work_log_modifications')->insert([
                // user_id és obligatori: hi va el titular; el comentari diu que ho ha fet l'app.
                'work_log_id' => $log->id, 'user_id' => $log->user_id, 'action' => 'modified',
                'old_values' => json_encode(['extra_hours_unauthorized' => $hores]),
                'new_values' => json_encode(['extra_hours_unauthorized' => 0, 'automatic' => true]),
                'comment' => self::MARCA . "{$minuts} min de més dins del marge de {$marge}: no compten",
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return true;
    }
}
