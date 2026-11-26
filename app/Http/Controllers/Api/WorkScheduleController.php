<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WorkSchedule;
use Illuminate\Http\Request;

class WorkScheduleController extends Controller
{
    /**
     * Gestió veu tots els quadres horaris; el treballador, NOMÉS el seu.
     * Fins ara qualsevol persona autenticada se'ls baixava tots (els 64 de la
     * plantilla sencera), que és saber l'horari de tothom sense cap necessitat.
     */
    public function index(Request $request)
    {
        $u = $request->user();
        if ($u && $u->isStaff()) {
            return response()->json(WorkSchedule::all());
        }

        return response()->json(
            $u && $u->work_schedule_id
                ? WorkSchedule::where('id', $u->work_schedule_id)->get()
                : collect()
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            // El nom i les hores es poden deixar buits: surten de l'horari (nom automàtic).
            'name' => 'nullable|string|max:255',
            'total_hours_weekly' => 'nullable|numeric|min:0',
            'days' => 'required|array',
            'rotacio' => 'nullable|array',
            'rotacio.inici' => 'nullable|date',
            'rotacio.mode' => 'nullable|in:mes,alternes',
            'rotacio.setmanes' => 'required_with:rotacio|array|max:' . (WorkSchedule::MAX_SETMANES - 1),
        ]);

        // Blindatge: normalitzar l'estructura de days (day/active/start/end) perquè
        // no entrin jornades malformades que un consumidor (domi) llegiria com "no treballa".
        $data['days'] = WorkSchedule::normalizeDays($data['days']);
        $data['rotacio'] = WorkSchedule::normalizeRotacio($data['rotacio'] ?? null);

        // No es creen plantilles repetides (RRHH, 19-10-2026: n'hi havia desenes d'iguals): si ja n'hi
        // ha una amb els mateixos dies i hores, es torna aquella i qui la demanava la fa servir.
        $signatura = WorkSchedule::signatura($data['days'], $data['rotacio']);
        if ($signatura !== '') {
            $igual = WorkSchedule::orderBy('id')->get()->first(fn ($s) => WorkSchedule::signatura($s->days, $s->rotacio) === $signatura);
            if ($igual) {
                return response()->json(array_merge($igual->toArray(), ['reutilitzada' => true]));
            }
        }

        $data['name'] = trim((string) ($data['name'] ?? '')) ?: (WorkSchedule::nomAutomatic($data['days']) ?: 'Sense horari');
        $data['total_hours_weekly'] ??= round(WorkSchedule::minutsSetmanalsMitjos($data['days'], $data['rotacio']) / 60, 2);

        return response()->json(WorkSchedule::create($data), 201);
    }

    /** Mateix criteri que el llistat: el propi quadre o gestió. */
    public function show(Request $request, WorkSchedule $workSchedule)
    {
        $u = $request->user();
        abort_unless($u && ($u->isStaff() || (int) $u->work_schedule_id === (int) $workSchedule->id),
            403, 'No autoritzat');

        return response()->json($workSchedule);
    }

    public function update(Request $request, WorkSchedule $workSchedule)
    {
        $data = $request->validate([
            'name' => 'string|max:255',
            'total_hours_weekly' => 'numeric|min:0',
            'days' => 'array',
            'rotacio' => 'nullable|array',
            'rotacio.inici' => 'nullable|date',
            'rotacio.mode' => 'nullable|in:mes,alternes',
            'rotacio.setmanes' => 'required_with:rotacio|array|max:' . (WorkSchedule::MAX_SETMANES - 1),
        ]);

        if (array_key_exists('days', $data)) {
            $data['days'] = WorkSchedule::normalizeDays($data['days']);
        }
        if (array_key_exists('rotacio', $data)) {
            $data['rotacio'] = WorkSchedule::normalizeRotacio($data['rotacio']);
        }

        $request->validate(\App\Services\CanviHorari::regles());
        $fotoAbans = \App\Services\CanviHorari::foto($workSchedule->fresh());
        $workSchedule->update($data);
        if (array_key_exists('days', $data) || array_key_exists('rotacio', $data)) {
            $fotoAra = \App\Services\CanviHorari::foto($workSchedule->fresh());
            foreach (\App\Models\User::where('work_schedule_id', $workSchedule->id)->get() as $persona) {
                \App\Services\CanviHorari::registra($persona, $fotoAbans, $fotoAra, $request);
            }
        }

        // Horari nou: es tornen a calcular els trams dels fitxatges pendents de qui el fa servir
        // (les hores de fitxatge no canvien; només si cada tram és dins o fora d'horari).
        $recalculats = 0;
        if (array_key_exists('days', $data) || array_key_exists('rotacio', $data)) {
            $recalculats = app(\App\Services\RecalculaTrams::class)
                ->perUsuaris(\App\Models\User::where('work_schedule_id', $workSchedule->id)->pluck('id'), $request->user());
        }

        return response()->json(array_merge($workSchedule->fresh()->toArray(), ['trams_recalculats' => $recalculats]));
    }
}
