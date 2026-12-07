<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WorkLog;
use App\Services\HorariDia;
use App\Services\SaldoMinuts;
use Carbon\Carbon;

/**
 * GET /api/v1/work-logs/{workLog}/desglos — d'on surten els minuts d'un fitxatge: l'horari d'aquell dia
 * contra el que s'ha fitxat, i què s'ha fet després amb la diferència. Només llegeix.
 */
class DesglosMinutsController extends Controller
{
    public function show(WorkLog $workLog)
    {
        if (! $workLog->getRawOriginal('end_time')) {
            return response()->json(['message' => "La jornada encara és oberta: no hi ha res a desglossar."], 422);
        }
        $dia = substr((string) $workLog->getRawOriginal('date'), 0, 10);
        $inici = Carbon::parse($workLog->getRawOriginal('start_time'), 'Europe/Madrid')->seconds(0);
        $fi = Carbon::parse($workLog->getRawOriginal('end_time'), 'Europe/Madrid')->seconds(0);
        $persona = $workLog->user;
        $finestres = HorariDia::finestres($persona, $dia);

        // La mateixa jornada que fa servir el càlcul de les hores de més (WorkLogService::horesDeMes):
        // els trams del dia i, en un torn partit fitxat de seguit, el descans que queda enmig.
        $jornada = HorariDia::minuts(HorariDia::trams($persona, $dia));
        for ($i = 1; $i < count($finestres); $i++) {
            $de = $finestres[$i - 1][1]->max($inici);
            $a = $finestres[$i][0]->min($fi);
            if ($de->lt($a)) $jornada += $this->minuts($de, $a);
        }
        $senseHorari = $jornada <= 0;
        if ($senseHorari) $jornada = 480;

        // Entrada i sortida es comparen amb el límit de tram més proper. Positiu = temps de més.
        $entrada = $sortida = null;
        foreach ($finestres as [$ini, $final]) {
            $d = $this->minuts($inici, $ini);
            if ($entrada === null || abs($d) < abs($entrada['minuts'])) $entrada = ['horari' => $ini->format('H:i'), 'minuts' => $d];
            $d = $this->minuts($final, $fi);
            if ($sortida === null || abs($d) < abs($sortida['minuts'])) $sortida = ['horari' => $final->format('H:i'), 'minuts' => $d];
        }

        $fitxat = $this->minuts($inici, $fi);
        $apunt = SaldoMinuts::apuntDe($workLog->id);

        return response()->json([
            'persona' => $persona?->name,
            'dia' => $dia,
            'estat' => $workLog->status,
            'sense_horari' => $senseHorari,
            'horari' => array_map(fn ($f) => $f[0]->format('H:i') . '–' . $f[1]->format('H:i'), $finestres),
            'entrada' => ['fitxat' => $inici->format('H:i')] + ($entrada ?? ['horari' => null, 'minuts' => null]),
            'sortida' => ['fitxat' => $fi->format('H:i')] + ($sortida ?? ['horari' => null, 'minuts' => null]),
            'jornada_min' => $jornada,
            'fitxat_min' => $fitxat,
            'diferencia_min' => $fitxat - $jornada,
            'fora_zona_descomptats_min' => (int) round((float) $workLog->hours_out_of_area * 60),
            'bossa_min' => $apunt ? (int) $apunt['delta_aplicat'] : 0,
            'autoritzats_min' => (int) round((float) $workLog->extra_hours_authorized * 60),
            'denegats_min' => (int) $workLog->segments()->where('no_computa', true)->sum('duration_minutes'),
            'per_decidir_min' => $workLog->status === 'rejected' ? 0 : (int) round((float) $workLog->extra_hours_unauthorized * 60),
        ]);
    }

    private function minuts(Carbon $de, Carbon $a): int
    {
        return intdiv($a->getTimestamp() - $de->getTimestamp(), 60);
    }
}
