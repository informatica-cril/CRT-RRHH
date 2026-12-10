<?php

namespace App\Services;

use App\Models\WorkLog;
use App\Models\WorkLogSegment;
use Carbon\Carbon;

/**
 * El temps de més denegat deixa de comptar. Abans «Denegar» només posava les hores de més a zero i el
 * tram fora d'horari es quedava pendent: en aprovar el fitxatge, s'aprovava i comptava igualment.
 *
 * No és un tram «rebutjat» (això demana audiència prèvia i obre evidència disciplinària): queda
 * pendent i marcat amb no_computa, i les aprovacions en bloc no el toquen. Si només es denega una part
 * del tram (la resta compensa haver entrat tard o sortit abans), el tram es parteix: es denega el
 * tros més allunyat de l'horari. RRHH ho pot desfer aprovant aquella part des del detall.
 */
final class HoresDenegades
{
    /** Les hores es guarden amb 2 decimals: un minut de diferència és arrodoniment. */
    private const ARRODONIMENT_MIN = 1;

    public static function aplica(WorkLog $log, int $minuts, ?int $autorId): void
    {
        // Primer els de dins de zona; si no n'hi ha prou, els de fora de zona (si no, en aprovar el fitxatge
        // el temps denegat tornava a comptar).
        $trams = $log->segments()->where('in_schedule', false)->whereNull('kind')
            ->where('status', '!=', 'rejected')->where('no_computa', false)
            ->reorder('in_zone', 'desc')->orderBy('segment_number', 'desc')->get();

        foreach ($trams as $tram) {
            if ($minuts <= 0) break;
            $durada = (int) $tram->duration_minutes;
            if ($durada <= 0) continue;
            $decisio = ['status' => 'pending', 'no_computa' => true, 'modified_by' => $autorId, 'modified_at' => now()];

            if ($durada <= $minuts + self::ARRODONIMENT_MIN) {
                $tram->update($decisio);
                $minuts -= $durada;
                continue;
            }
            self::parteix($log, $tram, $minuts, $decisio);
            $minuts = 0;
        }

        $log->recalcularEfectivo();
    }

    private static function parteix(WorkLog $log, WorkLogSegment $tram, int $minuts, array $decisio): void
    {
        $inici = Carbon::parse($tram->getRawOriginal('start_time'), 'Europe/Madrid');
        $fi = Carbon::parse($tram->getRawOriginal('end_time'), 'Europe/Madrid');
        // Abans d'entrar a l'horari es denega el principi; en qualsevol altre cas, el final.
        $esEntrada = $tram->getRawOriginal('start_time') === $log->getRawOriginal('start_time')
            && $tram->getRawOriginal('end_time') !== $log->getRawOriginal('end_time');
        $tall = $esEntrada ? $inici->copy()->addMinutes($minuts) : $fi->copy()->subMinutes($minuts);

        WorkLogSegment::where('work_log_id', $log->id)->where('segment_number', '>', $tram->segment_number)
            ->increment('segment_number');

        $segon = $tram->replicate();
        $segon->segment_number = $tram->segment_number + 1;
        $segon->start_time = $tall;
        $segon->end_time = $fi;
        $segon->start_lat = null;
        $segon->start_lng = null;
        $segon->duration_minutes = $esEntrada ? (int) $tram->duration_minutes - $minuts : $minuts;

        $tram->end_time = $tall;
        $tram->end_lat = null;
        $tram->end_lng = null;
        $tram->duration_minutes = $esEntrada ? $minuts : (int) $tram->duration_minutes - $minuts;

        ($esEntrada ? $tram : $segon)->fill($decisio);
        $tram->save();
        $segon->save();
    }
}
