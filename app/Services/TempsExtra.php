<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\TempsExtraJustificacio;
use App\Models\WorkLog;
use Carbon\Carbon;

/**
 * Temps fet fora de l'horari d'una jornada, per demanar-ne la justificació en fitxar la sortida.
 * Se suma el d'abans d'entrar, el de després de plegar i el de la pausa d'un horari partit, encara que
 * la persona hagi entrat tard (recuperar hores també s'explica). L'horari és el del servidor (HorariDia:
 * quadrant o plantilla). Un dia sense horari, compta tot el temps fitxat.
 * No toca cap hora ni cap tram: només crea la petició de justificació.
 */
final class TempsExtra
{
    /** Es demana la justificació quan se'n passa (16 o més): fins a 15 és el mateix marge que l'aprovació automàtica. */
    public const MARGE_MIN = 15;

    /** El que queda escrit si la persona no ho explica. */
    public const MISSATGE_AUTOMATIC = 'Excés de jornada';

    /** @return array{minuts:int,abans:int,despres:int,sense_horari:bool,horari:?string,hora_fi:?string} */
    public static function calcula(WorkLog $log): array
    {
        $inici = Carbon::parse($log->getRawOriginal('start_time'), 'Europe/Madrid')->seconds(0);
        $fi = Carbon::parse($log->getRawOriginal('end_time'), 'Europe/Madrid')->seconds(0);
        $total = max(0, (int) $inici->diffInMinutes($fi, false));
        $dia = $inici->toDateString();
        // En un festiu no hi ha horari, excepte si el quadrant hi posa torn expressament.
        $festiu = Holiday::whereDate('date', $dia)->exists() && ! HorariDia::teQuadrant($log->user_id, $dia);
        $trams = $festiu ? [] : HorariDia::trams($log->user, $dia);
        if (! $trams) {
            return ['minuts' => $total, 'abans' => 0, 'despres' => 0, 'sense_horari' => true, 'horari' => null, 'hora_fi' => null];
        }

        $finestres = HorariDia::finestres($log->user, $dia);
        $dins = 0;
        foreach ($finestres as [$a, $b]) {
            $dins += max(0, (int) $inici->max($a)->diffInMinutes($fi->min($b), false));
        }
        $primer = $finestres[0][0];
        $ultim = $finestres[count($finestres) - 1][1];

        return [
            'minuts' => max(0, $total - $dins),
            'abans' => min($total, max(0, (int) $inici->diffInMinutes($primer, false))),
            'despres' => min($total, max(0, (int) $ultim->diffInMinutes($fi, false))),
            'sense_horari' => false,
            'horari' => implode(' i ', array_map(fn ($t) => "{$t['start']}-{$t['end']}", $trams)),
            'hora_fi' => $trams[count($trams) - 1]['end'],
        ];
    }

    /** En fitxar la sortida la persona mateixa: si passa del llindar, queda la justificació per omplir. */
    public static function demana(WorkLog $log): ?TempsExtraJustificacio
    {
        if (! $log->getRawOriginal('start_time') || ! $log->getRawOriginal('end_time')) return null;
        $c = self::calcula($log);
        if ($c['minuts'] <= self::MARGE_MIN) return null;

        return TempsExtraJustificacio::firstOrCreate(['work_log_id' => $log->id], [
            'user_id' => $log->user_id, 'minuts' => $c['minuts'], 'minuts_abans' => $c['abans'],
            'minuts_despres' => $c['despres'], 'sense_horari' => $c['sense_horari'],
            'horari_previst' => $c['horari'], 'hora_fi_prevista' => $c['hora_fi'],
            'motiu' => 'exces_jornada', 'explicacio' => self::MISSATGE_AUTOMATIC, 'automatica' => true,
        ]);
    }
}
