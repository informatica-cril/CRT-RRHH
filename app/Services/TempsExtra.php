<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\TempsExtraJustificacio;
use App\Models\WorkLog;
use Carbon\Carbon;

/**
 * Temps fet fora de l'horari d'una jornada. En fitxar la sortida es fa el compte TOTAL (RRHH, 22-12-2026):
 * el que s'ha fet abans d'entrar i després de plegar, menys el que s'ha entrat tard o plegat d'hora. Només
 * si passa de MARGE_JUSTIFICACIO es demana el motiu. La pausa d'un horari partit no compta i un dia sense
 * horari no es demana. L'horari és el del servidor (HorariDia: quadrant o plantilla).
 * No toca cap hora ni cap tram: només crea la petició de justificació.
 */
final class TempsExtra
{
    /** Marge de l'aprovació automàtica per al temps total fora d'horari. */
    public const MARGE_MIN = 15;

    /** Es demana el motiu quan el total de més passa d'això (16 o més). */
    public const MARGE_JUSTIFICACIO = 15;

    /** Des d'aquest dia la petició es fa pel total; les anteriors només valien pel temps de després de plegar. */
    public const TOTAL_DES_DE = '2026-12-22';

    /** El que queda escrit si la persona no ho explica. */
    public const MISSATGE_AUTOMATIC = 'Excés de jornada';

    /** @return array{minuts:int,net:int,abans:int,despres:int,sense_horari:bool,horari:?string,hora_fi:?string} */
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
            return ['minuts' => $total, 'net' => $total, 'abans' => 0, 'despres' => 0, 'sense_horari' => true, 'horari' => null, 'hora_fi' => null];
        }

        $finestres = HorariDia::finestres($log->user, $dia);
        $dins = 0;
        $trepitjats = [];
        foreach ($finestres as [$a, $b]) {
            $minuts = max(0, (int) $inici->max($a)->diffInMinutes($fi->min($b), false));
            $dins += $minuts;
            if ($minuts > 0) $trepitjats[] = [$a, $b];
        }
        // El que falta als trams que s'han fet: entrar tard al primer i plegar d'hora de l'últim.
        $falta = $trepitjats
            ? max(0, (int) $trepitjats[0][0]->diffInMinutes($inici, false))
                + max(0, (int) $fi->diffInMinutes($trepitjats[count($trepitjats) - 1][1], false))
            : 0;
        $primer = $finestres[0][0];
        $ultim = $finestres[count($finestres) - 1][1];

        return [
            'minuts' => max(0, $total - $dins),
            'net' => max(0, min($total, max(0, (int) $inici->diffInMinutes($primer, false))) + min($total, max(0, (int) $ultim->diffInMinutes($fi, false))) - $falta),
            'abans' => min($total, max(0, (int) $inici->diffInMinutes($primer, false))),
            'despres' => min($total, max(0, (int) $ultim->diffInMinutes($fi, false))),
            'sense_horari' => false,
            'horari' => implode(' i ', array_map(fn ($t) => "{$t['start']}-{$t['end']}", $trams)),
            'hora_fi' => $trams[count($trams) - 1]['end'],
        ];
    }

    /** En fitxar la sortida la persona mateixa: si plega passat el llindar, queda la justificació per omplir. */
    public static function demana(WorkLog $log): ?TempsExtraJustificacio
    {
        if (! $log->getRawOriginal('start_time') || ! $log->getRawOriginal('end_time')) return null;
        $c = self::calcula($log);
        if ($c['sense_horari'] || $c['net'] <= self::MARGE_JUSTIFICACIO) return null;

        return TempsExtraJustificacio::firstOrCreate(['work_log_id' => $log->id], [
            'user_id' => $log->user_id, 'minuts' => $c['net'], 'minuts_abans' => $c['abans'],
            'minuts_despres' => $c['despres'], 'sense_horari' => $c['sense_horari'],
            'horari_previst' => $c['horari'], 'hora_fi_prevista' => $c['hora_fi'],
            'motiu' => 'exces_jornada', 'explicacio' => self::MISSATGE_AUTOMATIC, 'automatica' => true,
        ]);
    }
}
