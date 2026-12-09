<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CanviSollicitud;
use App\Models\WorkSchedule;
use App\Services\AplicaCanvi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Propostes de canvi de zona o d'horari de les persones de domiciliària. La persona la fa des de la seva app;
 * RRHH o el Superior l'accepten (s'aplica sola) o la rebutgen (tot continua igual).
 */
class CanviSollicitudController extends Controller
{
    private const RELACIONS = ['user:id,name,work_type,work_schedule_id', 'resolutor:id,name'];

    /** Les meves propostes i com és ara la meva zona i el meu horari. */
    public function meves(Request $request)
    {
        $u = $request->user();
        $llista = CanviSollicitud::with('resolutor:id,name')->where('user_id', $u->id)->latest()->limit(50)->get();

        return response()->json([
            'pot_proposar' => in_array($u->work_type, CanviSollicitud::TREBALLS_AMB_ZONA, true),
            'tipus_zona' => AplicaCanvi::tipusZona($u),
            'ara' => AplicaCanvi::situacio($u),
            'sollicituds' => $llista->each(fn ($s) => $this->amb($s)),
        ]);
    }

    public function vistes(Request $request)
    {
        CanviSollicitud::where('user_id', $request->user()->id)->whereIn('estat', ['acceptada', 'rebutjada'])->update(['vist_treballador_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function store(Request $request)
    {
        $u = $request->user();
        abort_unless(in_array($u->work_type, CanviSollicitud::TREBALLS_AMB_ZONA, true), 403, 'Aquesta opció és per a les persones de domiciliària.');
        $tipusZona = AplicaCanvi::tipusZona($u);

        $ambZona = $request->input('tipus') === 'zona';
        $data = $request->validate([
            'tipus' => ['required', Rule::in(CanviSollicitud::TIPUS)],
            'motiu' => 'required|string|min:10|max:2000',
            'data_efecte' => 'nullable|date_format:Y-m-d|after_or_equal:' . now('Europe/Madrid')->toDateString(),
            'postal_codes' => [Rule::requiredIf($ambZona && $tipusZona === 'CP'), 'nullable', 'array', 'max:200'],
            'postal_codes.*' => 'string|regex:/^\d{5}$/',
            'municipalities' => [Rule::requiredIf($ambZona && $tipusZona === 'MUNICIPALITY'), 'nullable', 'array', 'max:60'],
            'municipalities.*' => 'string|max:60',
            // Horari escrit per la persona: un tram per dia (0=Dg..6=Ds).
            'days' => [Rule::requiredIf($request->input('tipus') === 'horari'), 'nullable', 'array', 'min:1', 'max:7'],
            'days.*.day' => 'required|integer|between:0,6',
            'days.*.start' => ['required', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'days.*.end' => ['required', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
        ]);
        abort_if(CanviSollicitud::where('user_id', $u->id)->where('tipus', $data['tipus'])->where('estat', 'pendent')->exists(),
            422, 'Ja tens una proposta d\'aquest tipus pendent. Cancel·la-la o espera la resposta.');

        $ara = AplicaCanvi::situacio($u);
        if ($data['tipus'] === 'zona') {
            $camp = $tipusZona === 'CP' ? 'postal_codes' : 'municipalities';
            $valors = array_values(array_unique(array_map('strval', $data[$camp] ?? [])));
            abort_if(! $valors, 422, $tipusZona === 'CP' ? 'Tria almenys un codi postal.' : 'Tria almenys un municipi.');
            sort($valors);
            $proposta = [$camp => $valors];
            $actual = $ara['zona'][$camp] ?? [];
            sort($actual);
            abort_if($actual === $valors, 422, 'És la zona que ja tens.');
            $efecte = $data['data_efecte'] ?? now('Europe/Madrid')->toDateString();
        } else {
            $dies = [];
            foreach ($data['days'] as $d) {
                $dies[(int) $d['day']] = ['day' => (int) $d['day'], 'active' => true, 'start' => substr(sprintf('%02d:%s', (int) $d['start'], substr($d['start'], -2)), 0, 5), 'end' => substr(sprintf('%02d:%s', (int) $d['end'], substr($d['end'], -2)), 0, 5)];
            }
            foreach ($dies as $d) abort_if($d['end'] <= $d['start'], 422, 'L\'hora de sortida ha de ser després de l\'entrada.');
            $dies = array_values($dies);
            $proposta = ['days' => $dies];
            abort_if(WorkSchedule::signatura($dies) === WorkSchedule::signatura($u->workSchedule?->days ?? []), 422, 'És l\'horari que ja tens.');
            $efecte = null;   // s'aplica quan s'accepta
        }

        $s = CanviSollicitud::create(['user_id' => $u->id, 'tipus' => $data['tipus'], 'proposta' => $proposta, 'abans' => $ara,
            'motiu' => trim($data['motiu']), 'data_efecte' => $efecte, 'estat' => 'pendent']);

        return response()->json($this->amb($s), 201);
    }

    public function cancela(Request $request, CanviSollicitud $sollicitud)
    {
        abort_unless($sollicitud->user_id === $request->user()->id, 403);
        abort_unless($sollicitud->estat === 'pendent', 422, 'Aquesta proposta ja no es pot cancel·lar.');
        $sollicitud->update(['estat' => 'cancel·lada', 'resolta_at' => now()]);

        return response()->json($this->amb($sollicitud->fresh()));
    }

    /** Gestió (RRHH i Superior): llista amb com és ara i què es proposa. */
    public function index(Request $request)
    {
        $q = CanviSollicitud::with(self::RELACIONS)->latest();
        $request->query('estat') === 'pendent' ? $q->where('estat', 'pendent') : $q->whereIn('estat', ['pendent', 'acceptada', 'rebutjada']);

        return response()->json($q->limit(300)->get()->each(function ($s) {
            $this->amb($s);
            // Si encara és pendent, es mostra com és ara (no com era en enviar-ho).
            if ($s->estat === 'pendent' && $s->user) $s->setAttribute('ara', AplicaCanvi::situacio($s->user));
        }));
    }

    public function accepta(Request $request, CanviSollicitud $sollicitud)
    {
        abort_unless($sollicitud->estat === 'pendent', 422, 'Aquesta proposta ja està resolta.');
        $data = $request->validate(['nota' => 'nullable|string|max:2000']);
        $persona = $sollicitud->user()->firstOrFail();
        $avui = now('Europe/Madrid')->toDateString();

        DB::transaction(function () use ($sollicitud, $persona, $request, $data, $avui) {
            if ($sollicitud->tipus === 'zona') {
                $des = $sollicitud->data_efecte?->toDateString() ?: $avui;
                AplicaCanvi::zona($persona, $sollicitud->proposta, max($des, $avui));
            } else {
                AplicaCanvi::horari($persona, AplicaCanvi::horariDeDies($sollicitud->proposta, $persona), $request);
            }
            $sollicitud->update(['estat' => 'acceptada', 'resolta_per' => $request->user()->id, 'resolta_at' => now(), 'resposta' => $data['nota'] ?? null]);
            AuditLog::create(['user_id' => $request->user()->id, 'action' => 'CANVI_ACCEPTAT', 'entity_type' => 'user', 'entity_id' => $persona->id,
                'description' => mb_substr("Proposta de canvi de {$sollicitud->tipus} acceptada: " . json_encode($sollicitud->proposta), 0, 2000)]);
        });

        return response()->json($this->amb($sollicitud->fresh(self::RELACIONS)));
    }

    public function rebutja(Request $request, CanviSollicitud $sollicitud)
    {
        abort_unless($sollicitud->estat === 'pendent', 422, 'Aquesta proposta ja està resolta.');
        $data = $request->validate(['motiu' => 'required|string|min:5|max:2000']);
        $sollicitud->update(['estat' => 'rebutjada', 'resolta_per' => $request->user()->id, 'resolta_at' => now(), 'resposta' => trim($data['motiu'])]);
        AuditLog::create(['user_id' => $request->user()->id, 'action' => 'CANVI_REBUTJAT', 'entity_type' => 'user', 'entity_id' => $sollicitud->user_id,
            'description' => mb_substr("Proposta de canvi de {$sollicitud->tipus} rebutjada: " . trim($data['motiu']), 0, 2000)]);

        return response()->json($this->amb($sollicitud->fresh(self::RELACIONS)));
    }

    /** Afegeix el nom de l'horari proposat perquè la pantalla no l'hagi de buscar. */
    private function amb(CanviSollicitud $s): CanviSollicitud
    {
        if ($s->tipus === 'horari') {
            $p = $s->proposta;
            $s->setAttribute('proposta_nom', isset($p['days']) ? WorkSchedule::nomAutomatic($p['days']) : WorkSchedule::find($p['work_schedule_id'] ?? 0)?->name);
        }

        return $s;
    }
}
