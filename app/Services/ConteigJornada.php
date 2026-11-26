<?php

namespace App\Services;

use App\Models\Absence;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkLog;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Tres comptes per persona i dia, tots calculats del registre de jornada, sense modificar-lo:
 *   previst    = el que marca l'horari (quadrant o plantilla), sense festius ni permisos aprovats;
 *   real       = el temps entre l'entrada i la sortida fitxades;
 *   computable = el que compta segons el que s'ha validat (trams aprovats).
 * A més: pendent de validar, denegat i rebutjat.
 * La plantilla setmanal no té històric: un dia passat sense quadrant surt amb la plantilla d'ara.
 */
final class ConteigJornada
{
    private const CAMPS = ['previst', 'real', 'computable', 'pendent', 'denegat', 'rebutjat'];

    /** @return Collection<int,array> una fila per persona i dia amb alguna cosa. */
    public static function dies(Collection $persones, Carbon $des, Carbon $fins): Collection
    {
        $ids = $persones->pluck('id');
        $logs = WorkLog::whereIn('user_id', $ids)
            ->whereDate('date', '>=', $des->toDateString())->whereDate('date', '<=', $fins->toDateString())
            ->with(['segments', 'justificacioExtra'])->orderBy('start_time')->get()
            ->groupBy(fn ($l) => $l->user_id . '|' . substr((string) $l->getRawOriginal('date'), 0, 10));
        $festius = Holiday::whereDate('date', '>=', $des->toDateString())->whereDate('date', '<=', $fins->toDateString())->get()
            ->mapWithKeys(fn ($h) => [substr((string) $h->date, 0, 10) => $h->name]);
        $absencies = Absence::with('absenceType:id,name')->whereIn('user_id', $ids)->where('approved', true)
            ->whereDate('start_date', '<=', $fins->toDateString())->whereDate('end_date', '>=', $des->toDateString())
            ->get()->groupBy('user_id');
        $avui = now('Europe/Madrid')->toDateString();

        $files = collect();
        foreach ($persones as $p) {
            // Abans d'existir la persona a l'aplicació no hi ha previst.
            $alta = $p->created_at ? $p->created_at->toDateString() : null;
            for ($d = $des->copy(); $d->lte($fins); $d->addDay()) {
                $dia = $d->toDateString();
                if ($dia > $avui) break;
                $delDia = $logs->get($p->id . '|' . $dia, collect());
                // Avui només compta quan ja hi ha una jornada tancada: si no, tot sortiria com a pendent de fer.
                if ($dia === $avui && ! $delDia->contains(fn ($l) => $l->getRawOriginal('end_time'))) continue;

                $f = array_fill_keys(self::CAMPS, 0);
                $notes = [];
                if (! $alta || $dia >= $alta || $delDia->isNotEmpty()) {
                    $f['previst'] = self::previst($p, $dia, $festius, $absencies->get($p->id, collect()), $notes);
                }
                $justificacions = [];
                foreach ($delDia as $l) self::suma($l, $f, $notes, $justificacions);
                // Un dia amb previst 0 per festiu o permís es mostra, amb el perquè.
                if (! array_sum($f) && ! $delDia->count() && ! $notes) continue;

                $files->push(['user_id' => $p->id, 'persona' => $p->name, 'dia' => $dia] + $f
                    + ['notes' => array_values(array_unique($notes)), 'justificacions' => $justificacions]);
            }
        }

        return $files;
    }

    /** Agrupa les files per persona i dia, setmana (dilluns) o mes. */
    public static function agrupa(Collection $dies, string $per): Collection
    {
        return $dies->groupBy(fn ($f) => $f['user_id'] . '|' . match ($per) {
            'setmana' => Carbon::parse($f['dia'])->startOfWeek(Carbon::MONDAY)->toDateString(),
            'mes' => substr($f['dia'], 0, 7),
            default => $f['dia'],
        })->map(function (Collection $g, string $clau) {
            $fila = ['user_id' => $g->first()['user_id'], 'persona' => $g->first()['persona'], 'periode' => explode('|', $clau)[1]];
            foreach (self::CAMPS as $c) $fila[$c] = $g->sum($c);
            $fila['diferencia'] = $fila['real'] - $fila['previst'];
            $fila['notes'] = $g->flatMap(fn ($f) => $f['notes'])->unique()->values()->all();
            $fila['justificacions'] = $g->flatMap(fn ($f) => $f['justificacions'])->values()->all();

            return $fila;
        })->values()->sortBy([['persona', 'asc'], ['periode', 'asc']])->values();
    }

    private static function previst(User $p, string $dia, Collection $festius, Collection $absencies, array &$notes): int
    {
        $minuts = HorariDia::minuts(HorariDia::trams($p, $dia));
        // Un festiu no té hores previstes, excepte si el quadrant hi posa torn expressament.
        if ($festius->has($dia) && ! HorariDia::teQuadrant($p->id, $dia)) {
            $notes[] = 'Festiu: ' . $festius[$dia];

            return 0;
        }
        foreach ($absencies as $a) {
            if ($a->start_date->toDateString() > $dia || $a->end_date->toDateString() < $dia) continue;
            $notes[] = $a->absenceType?->name ?? 'Permís';
            $minuts = $a->minuts ? max(0, $minuts - (int) $a->minuts) : 0;
        }

        return $minuts;
    }

    private static function suma(WorkLog $l, array &$f, array &$notes, array &$justificacions): void
    {
        $ini = $l->getRawOriginal('start_time');
        $fi = $l->getRawOriginal('end_time');
        if (! $ini || ! $fi) {
            $notes[] = 'Sense sortida';

            return;
        }
        $real = max(0, (int) Carbon::parse($ini)->seconds(0)->diffInMinutes(Carbon::parse($fi)->seconds(0), false));
        $f['real'] += $real;
        if ($j = $l->justificacioExtra) {
            $justificacions[] = $j->toArray() + ['dia' => substr((string) $ini, 0, 10)];
        }
        if ($l->status === 'rejected') {
            $f['rebutjat'] += $real;
            $notes[] = 'Fitxatge rebutjat';

            return;
        }
        $trams = $l->segments;
        if ($l->segmented && $trams->isNotEmpty()) {
            $f['computable'] += (int) $trams->where('status', 'approved')->sum('duration_minutes');
            $f['pendent'] += (int) $trams->where('status', 'pending')->where('no_computa', false)->sum('duration_minutes');
            $f['denegat'] += (int) $trams->where('no_computa', true)->sum('duration_minutes');
            $f['rebutjat'] += (int) $trams->where('status', 'rejected')->sum('duration_minutes');
        } else {
            $minuts = (int) round((float) ($l->effective_hours ?? $l->hours_worked ?? 0) * 60);
            $f[$l->status === 'approved' ? 'computable' : 'pendent'] += $minuts;
        }
    }
}
