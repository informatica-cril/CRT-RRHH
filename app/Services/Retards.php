<?php

namespace App\Services;

use App\Models\Absence;
use App\Models\Holiday;
use App\Models\WorkLog;
use Carbon\Carbon;

/**
 * Entrades amb més de 15 minuts de retard (RRHH, 07-12-2026). Només informa: no bloqueja el fitxatge ni
 * desa res. Es mira l'entrada contra l'inici del tram de l'horari d'aquell dia.
 *
 * No és retard: tornar a fitxar dins d'un tram que ja s'havia començat, tenir un permís o una absència
 * aprovada aquell dia (amb un permís d'hores, es compta des que s'acaba) ni un festiu sense torn.
 */
final class Retards
{
    public const MARGE_MIN = 15;

    /** @return array<int,int> id del fitxatge => minuts de retard (només els que passen del marge). */
    public static function de(iterable $ids): array
    {
        $logs = WorkLog::with('user.workSchedule')->whereIn('id', collect($ids)->all())->where('status', '!=', 'rejected')->get();
        $retards = [];
        foreach ($logs as $log) {
            $minuts = self::minuts($log);
            if ($minuts > self::MARGE_MIN) $retards[$log->id] = $minuts;
        }

        return $retards;
    }

    private static function minuts(WorkLog $log): int
    {
        if (! $log->getRawOriginal('start_time') || $log->fitxatge_automatic || ! $log->user) return 0;
        $dia = substr((string) $log->getRawOriginal('date'), 0, 10);
        $entrada = Carbon::parse($log->getRawOriginal('start_time'), 'Europe/Madrid')->seconds(0);

        // El tram en què cau l'entrada. Abans d'hora o després d'acabar no és un retard d'aquest tram.
        $tram = collect(HorariDia::finestres($log->user, $dia))->first(fn ($f) => $entrada->gt($f[0]) && $entrada->lt($f[1]));
        if (! $tram) return 0;
        [$inici] = $tram;

        $jaHavienEntrat = WorkLog::where('user_id', $log->user_id)->whereDate('date', $dia)->where('status', '!=', 'rejected')
            ->where('start_time', '<', $log->getRawOriginal('start_time'))
            ->where('end_time', '>', $inici->toDateTimeString())->exists();
        if ($jaHavienEntrat) return 0;

        if (Holiday::whereDate('date', $dia)->exists() && ! HorariDia::teQuadrant($log->user_id, $dia)) return 0;

        $permisos = Absence::where('user_id', $log->user_id)->where('approved', true)
            ->whereDate('start_date', '<=', $dia)->whereDate('end_date', '>=', $dia)->get();
        foreach ($permisos as $p) {
            if (! $p->hora_inici || ! $p->hora_fi) return 0;   // dia sencer
            $de = Carbon::parse("{$dia} " . substr((string) $p->hora_inici, 0, 5), 'Europe/Madrid');
            $a = Carbon::parse("{$dia} " . substr((string) $p->hora_fi, 0, 5), 'Europe/Madrid');
            if ($de->lte($inici) && $a->gt($inici)) $inici = $a;
        }

        return max(0, intdiv($entrada->getTimestamp() - $inici->getTimestamp(), 60));
    }
}
