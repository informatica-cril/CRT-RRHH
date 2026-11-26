<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\HorariHistoric;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Quan canvia l'horari d'una persona, desa el que tenia perquè els dies anteriors no canviïn.
 *
 * «Des de» és el primer dia en què val l'horari nou: avui o un dia passat, mai un de futur (la fitxa i
 * l'app llegeixen la plantilla actual com la d'avui; els canvis futurs es fan al quadrant).
 */
final class CanviHorari
{
    /** Camps que pot enviar la web amb el canvi. Sense cap, val des d'avui. */
    public static function regles(): array
    {
        return [
            'horari_des' => 'nullable|date_format:Y-m-d|before_or_equal:' . now('Europe/Madrid')->toDateString(),
            // «És una correcció d'un error»: no es conserva el que hi havia fins ara.
            'horari_correccio' => 'nullable|boolean',
        ];
    }

    /** Còpia de com és un horari ara, per desar-la després del canvi. Null si no en té. */
    public static function foto(?WorkSchedule $horari): ?array
    {
        if (! $horari) return null;

        return [
            'work_schedule_id' => $horari->id, 'nom' => $horari->name,
            'days' => WorkSchedule::normalizeDays($horari->days), 'rotacio' => $horari->rotacio,
        ];
    }

    /**
     * @param array|null $abans  foto() de l'horari que tenia
     * @param array|null $ara    foto() de l'horari que té a partir d'ara
     */
    public static function registra(User $persona, ?array $abans, ?array $ara, Request $request): void
    {
        // Primer horari que se li posa, correcció d'un error, o les mateixes hores amb un altre nom: res a conservar.
        if (! $abans || $request->boolean('horari_correccio')) return;
        if (WorkSchedule::signatura($abans['days'], $abans['rotacio'])
            === WorkSchedule::signatura($ara['days'] ?? [], $ara['rotacio'] ?? null)) return;

        $des = $request->input('horari_des') ?: now('Europe/Madrid')->toDateString();
        $fins = Carbon::parse($des)->subDay()->toDateString();
        $autor = $request->user()?->id;

        DB::transaction(function () use ($persona, $abans, $des, $fins, $autor) {
            $files = HorariHistoric::where('user_id', $persona->id)->orderBy('fins')->orderBy('id')->lockForUpdate()->get();
            $anterior = $files->filter(fn ($f) => $f->finsDia() < $des)->last()?->finsDia();
            $posteriors = $files->filter(fn ($f) => $f->finsDia() >= $des)->values();

            if ($posteriors->isEmpty()) {
                // Si ja hi ha una versió fins al dia d'abans (segon canvi el mateix dia), no cal cap altra.
                if ($anterior === null || $anterior < $fins) {
                    HorariHistoric::create($abans + ['user_id' => $persona->id, 'fins' => $fins, 'creat_per' => $autor]);
                }

                return;
            }

            // La data és dins d'un període ja tancat: l'horari nou val des d'aquell dia i el que venia després se substitueix.
            $retirades = $posteriors->map(fn ($f) => "fins {$f->finsDia()} «{$f->nom}» " . json_encode($f->days))->implode(' | ');
            $cobreix = $posteriors->first();
            if ($anterior !== null && $anterior >= $fins) {
                $cobreix->delete();
            } else {
                $cobreix->update(['fins' => $fins]);
            }
            $posteriors->slice(1)->each->delete();
            AuditLog::create([
                'user_id' => $autor, 'action' => 'HORARI_HISTORIC_SUBSTITUIT', 'entity_type' => 'user', 'entity_id' => $persona->id,
                'description' => mb_substr("Horari nou des del {$des}. Abans hi havia: {$retirades}", 0, 2000),
            ]);
        });
        HorariDia::oblida();
    }
}
