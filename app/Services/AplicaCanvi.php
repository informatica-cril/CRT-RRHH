<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\Zone;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Aplica sol el que una persona ha proposat i RRHH ha acceptat. Fa el mateix que la fitxa de la persona:
 * la zona amb una assignació nova (la de la mateixa mena que hi havia es tanca el dia abans) i l'horari
 * conservant el que tenia perquè els dies passats no canviïn.
 */
final class AplicaCanvi
{
    /** Com és ara la zona i l'horari de la persona (per mostrar-ho a qui revisa i desar-ho al registre). */
    public static function situacio(User $u): array
    {
        $tipus = self::tipusZona($u);
        $zona = null;
        if ($tipus) {
            $avui = now('Europe/Madrid')->toDateString();
            $z = $u->zones()->where('type', $tipus)->wherePivot('valid_from', '<=', $avui)
                ->where(fn ($q) => $q->whereNull('zone_worker.valid_to')->orWhere('zone_worker.valid_to', '>=', $avui))
                ->orderByDesc('zone_worker.valid_from')->first();
            $zona = $z ? ($tipus === 'CP' ? ['postal_codes' => array_values($z->postal_codes ?? [])] : ['municipalities' => array_values($z->municipalities ?? [])]) : null;
        }
        $h = $u->workSchedule;

        return ['zona' => $zona, 'horari' => $h ? ['work_schedule_id' => $h->id, 'nom' => $h->name, 'days' => array_values(array_filter(\App\Models\WorkSchedule::normalizeDays($h->days), fn ($d) => $d['active']))] : null];
    }

    /** Tipus de zona que té sentit per a la persona (CP a Barcelona, MUNICIPALITY al Vallès); null si no en té. */
    public static function tipusZona(User $u): ?string
    {
        return match ($u->work_type) {
            'DOMICILIARIA', 'DOMICILIARIA_AMBULATORIA' => 'CP',
            'DOMICILIARIA_VALLES' => 'MUNICIPALITY',
            default => null,
        };
    }

    public static function zona(User $u, array $proposta, string $des): void
    {
        $tipus = self::tipusZona($u);
        abort_if(! $tipus, 422, 'Aquesta persona no té zona.');
        $camp = $tipus === 'CP' ? 'postal_codes' : 'municipalities';
        $valors = array_values(array_unique(array_map('strval', $proposta[$camp] ?? [])));
        sort($valors);
        abort_if(! $valors, 422, 'La proposta no té cap zona.');

        DB::transaction(function () use ($u, $tipus, $camp, $valors, $des) {
            // La mateixa zona si ja existeix amb exactament aquests codis; si no, se'n crea una.
            $zona = Zone::where('type', $tipus)->get()->first(function (Zone $z) use ($camp, $valors) {
                $a = array_map('strval', $z->{$camp} ?? []);
                sort($a);

                return $a === $valors;
            });
            if (! $zona) {
                $zona = Zone::create([
                    'name' => ($tipus === 'CP' ? 'Zona CP ' : 'Zona Muni ') . $valors[0] . (count($valors) > 1 ? '...' : ''),
                    'type' => $tipus, 'province' => 'Barcelona', 'active' => true,
                    'postal_codes' => $tipus === 'CP' ? $valors : [], 'municipalities' => $tipus === 'CP' ? [] : $valors,
                ]);
            }

            // Igual que ZoneController::assignWorker: la nova substitueix la que hi havia oberta de la mateixa mena.
            DB::table('zone_worker')->where('user_id', $u->id)
                ->whereIn('zone_id', Zone::where('type', $tipus)->pluck('id'))
                ->whereNull('valid_to')->where('zone_id', '!=', $zona->id)
                ->update(['valid_to' => Carbon::parse($des)->subDay()->toDateString()]);
            $zona->users()->attach($u->id, ['valid_from' => $des, 'valid_to' => null]);

            // Camp antic que continua llegint la fitxa: el primer codi, només si la zona ja val.
            if ($tipus === 'CP' && $des <= now('Europe/Madrid')->toDateString()) {
                $u->forceFill(['postal_code_assigned' => $valors[0]])->save();
            }
        });
    }

    /** L'horari escrit per la persona: si ja hi ha una plantilla igual es fa servir aquella; si no, se'n crea una. */
    public static function horariDeDies(array $proposta, User $u): int
    {
        if (isset($proposta['work_schedule_id'])) return (int) $proposta['work_schedule_id'];
        $dies = WorkSchedule::normalizeDays($proposta['days'] ?? []);
        $sig = WorkSchedule::signatura($dies);
        $igual = WorkSchedule::orderBy('id')->get()->first(fn ($h) => WorkSchedule::signatura($h->days, $h->rotacio) === $sig);

        return $igual?->id ?? WorkSchedule::create([
            'name' => WorkSchedule::nomAutomatic($dies) ?: 'Sense horari', 'days' => $dies,
            'total_hours_weekly' => round(WorkSchedule::minutsSetmanals($dies) / 60, 2),
        ])->id;
    }

    public static function horari(User $u, int $horariId, Request $request): void
    {
        $horari = WorkSchedule::findOrFail($horariId);
        $abans = (int) $u->work_schedule_id;
        $foto = CanviHorari::foto(WorkSchedule::find($abans));
        $u->update(['work_schedule_id' => $horari->id]);
        if ($abans !== (int) $horari->id) {
            // Val des d'avui: els dies anteriors es continuen llegint amb l'horari que tenien.
            CanviHorari::registra($u, $foto, CanviHorari::foto($horari), $request);
            $u->unsetRelation('workSchedule');
            app(RecalculaTrams::class)->perUsuaris([$u->id], $request->user());
        }
    }
}
