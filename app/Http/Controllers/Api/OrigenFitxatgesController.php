<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\CentreIp;
use App\Support\DispositiuInfo;
use App\Support\FiltreDepartament;
use Illuminate\Http\Request;

/**
 * «Origen dels fitxatges»: des d'on i amb quin dispositiu fitxa cada persona (admin i RRHH).
 * Es llegeix de l'auditoria (FITXATGE_ENTRADA / FITXATGE_SORTIDA), per tant només hi ha dades des que
 * es va començar a anotar; no s'inventa res del passat.
 */
class OrigenFitxatgesController extends Controller
{
    private const ACCIONS = ['FITXATGE_ENTRADA', 'FITXATGE_SORTIDA'];

    private function validar(Request $request): void
    {
        $request->validate([
            'desde' => 'nullable|date_format:Y-m-d', 'fins' => 'nullable|date_format:Y-m-d',
            'user_id' => 'nullable|integer', 'departament_id' => 'nullable|integer', 'centre' => 'nullable|string|max:80',
            'ubicacio' => 'nullable|in:amb,sense', 'permis' => 'nullable|in:granted,denied,prompt',
            'moment' => 'nullable|in:ENTRADA,SORTIDA', 'q' => 'nullable|string|max:100',
        ]);
    }

    private function filtrada(Request $request)
    {
        $q = AuditLog::query()->whereIn('audit_logs.action', self::ACCIONS);
        if ($request->filled('desde')) $q->whereDate('audit_logs.created_at', '>=', $request->desde);
        if ($request->filled('fins')) $q->whereDate('audit_logs.created_at', '<=', $request->fins);
        if ($request->filled('user_id')) $q->where('audit_logs.user_id', $request->user_id);
        if ($request->filled('departament_id')) FiltreDepartament::aplica($q, $request->departament_id);
        if ($request->filled('moment')) $q->where('audit_logs.action', 'FITXATGE_' . $request->moment);
        if ($request->filled('ubicacio')) $q->where('audit_logs.ubicacio', $request->ubicacio === 'amb');
        if ($request->filled('permis')) $q->where('audit_logs.permis_ubicacio', $request->permis);
        if ($request->filled('centre')) CentreIp::filtra($q, $request->centre);
        if ($request->filled('q')) {
            $t = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->q) . '%';
            $q->where(fn ($w) => $w->where('audit_logs.ip_address', 'like', $t)->orWhere('audit_logs.user_agent', 'like', $t)
                ->orWhere('audit_logs.description', 'like', $t)->orWhereHas('user', fn ($u) => $u->where('name', 'like', $t)));
        }

        return $q;
    }

    /** Registre fitxatge a fitxatge (paginat). */
    public function index(Request $request)
    {
        $this->validar($request);
        $q = $this->filtrada($request)->with('user:id,name,role,work_type')->orderByDesc('audit_logs.created_at')->orderByDesc('audit_logs.id');

        return response()->json($q->paginate(min((int) $request->input('per_page', 100), 500)));
    }

    /** Xifres de dalt i una fila per persona amb com fitxa (mateixos filtres que el registre). */
    public function resum(Request $request)
    {
        $this->validar($request);
        $base = fn () => $this->filtrada($request);

        $persones = $base()->reorder()->join('users', 'users.id', '=', 'audit_logs.user_id')
            ->selectRaw("audit_logs.user_id, users.name, users.work_type, COUNT(*) as total,
                SUM(CASE WHEN audit_logs.ubicacio = 0 THEN 1 ELSE 0 END) as sense_ubicacio,
                MAX(audit_logs.id) as ultim_id, MAX(audit_logs.created_at) as ultim")
            ->groupBy('audit_logs.user_id', 'users.name', 'users.work_type')->orderBy('users.name')->get();

        // L'últim fitxatge de cada persona (dispositiu i centre), en una sola consulta.
        $ultims = AuditLog::whereIn('id', $persones->pluck('ultim_id'))->get()->keyBy('user_id');
        $llista = $persones->map(function ($p) use ($ultims) {
            $u = $ultims->get($p->user_id);

            return [
                'user_id' => $p->user_id, 'name' => $p->name, 'work_type' => $p->work_type,
                'total' => (int) $p->total,
                'sense_ubicacio' => (int) $p->sense_ubicacio, 'ultim' => $p->ultim,
                'ultim_dispositiu' => $u?->dispositiu['resum'] ?? null, 'ultim_centre' => $u?->centre,
            ];
        })->values();

        return response()->json([
            'total' => $base()->count(),
            'persones_n' => $llista->count(),
            'sense_ubicacio' => $base()->where('audit_logs.ubicacio', false)->count(),
            'permis_denegat' => $base()->where('audit_logs.permis_ubicacio', 'denied')->count(),
            'fora_centres' => CentreIp::filtra($base(), config('centres.fora', 'Fora dels centres'))->count(),
            'centres' => CentreIp::noms(),
            'departaments' => FiltreDepartament::opcions(),
            'persones' => $llista,
        ]);
    }

    /**
     * Llista de dispositius (mòbils, tauletes, ordinadors) des dels quals s'ha fitxat i qui els ha fet servir.
     * Agrupa per aparell (marca + model, o sistema si el model no es veu), no per versió del navegador.
     */
    public function dispositius(Request $request)
    {
        $this->validar($request);
        $files = $this->filtrada($request)->reorder()->whereNotNull('audit_logs.user_agent')
            ->selectRaw('audit_logs.user_agent, audit_logs.user_id, COUNT(*) as n, MAX(audit_logs.created_at) as ultim')
            ->groupBy('audit_logs.user_agent', 'audit_logs.user_id')->get();
        $usuaris = \App\Models\User::whereIn('id', $files->pluck('user_id')->unique())->get(['id', 'name'])->keyBy('id');
        $noms = $usuaris->pluck('name', 'id');

        $grups = [];
        foreach ($files as $f) {
            $d = DispositiuInfo::analitza($f->user_agent);
            $nom = trim(($d['marca'] ?? '') . ' ' . ($d['model'] ?? '')) ?: ($d['so'] ?: 'Desconegut');
            $clau = ($d['tipus'] ?? '?') . '|' . $nom;
            $g = &$grups[$clau];
            $g ??= ['dispositiu' => $nom, 'tipus' => $d['tipus'], 'registres' => 0, 'ultim' => null, 'persones' => []];
            $g['registres'] += (int) $f->n;
            $g['ultim'] = max((string) $g['ultim'], (string) $f->ultim);
            $g['persones'][$f->user_id] ??= ['user_id' => $f->user_id, 'name' => $noms[$f->user_id] ?? '—', 'n' => 0];
            $g['persones'][$f->user_id]['n'] += (int) $f->n;
            unset($g);
        }
        $llista = collect($grups)->map(function ($g) {
            $g['persones'] = collect($g['persones'])->sortByDesc('n')->values()->all();

            return $g;
        })->sortByDesc('registres')->values();

        return response()->json(['dispositius' => $llista, 'tipus' => $llista->pluck('tipus')->filter()->unique()->values()]);
    }

    public function export(Request $request)
    {
        $this->validar($request);
        $q = $this->filtrada($request)->with(['user:id,name,role,work_type', 'user.departments'])->orderByDesc('audit_logs.created_at')->orderByDesc('audit_logs.id');
        $neteja = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;

        try {
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => 'EXPORT_ORIGEN_FITXATGES', 'entity_type' => 'audit_logs',
                'description' => 'Exportació CSV de l\'origen dels fitxatges (filtres: ' . json_encode($request->only(['desde', 'fins', 'user_id', 'departament_id', 'centre', 'ubicacio', 'permis', 'moment', 'q']), JSON_UNESCAPED_UNICODE) . ')',
                'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 500),
            ]);
        } catch (\Throwable $e) { /* la traça no bloqueja */ }

        return response()->streamDownload(function () use ($q, $neteja) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, ['Data', 'Persona', 'Modalitat', 'Moment', 'Centre', 'IP', 'Marca', 'Model', 'Navegador', 'Sistema', 'Ubicació', 'Permís d\'ubicació', 'Detall', 'Departament'], ';');
            $n = 0;
            foreach ($q->lazyById(1000, 'audit_logs.id', 'id') as $l) {
                if (++$n > 50000) break;
                $d = DispositiuInfo::analitza($l->user_agent);
                fputcsv($o, array_map($neteja, [
                    $l->created_at?->format('Y-m-d H:i:s'), $l->user?->name ?? '', $l->user?->work_type ?? '',
                    $l->action === 'FITXATGE_SORTIDA' ? 'Sortida' : 'Entrada', $l->centre, $l->ip_address,
                    $d['marca'], $d['model'], $d['navegador'], $d['so'],
                    $l->ubicacio === null ? '' : ($l->ubicacio ? 'amb' : 'sense'),
                    ['granted' => 'concedit', 'denied' => 'denegat', 'prompt' => 'pendent'][$l->permis_ubicacio] ?? '', $l->description,
                    FiltreDepartament::text($l->user),
                ]), ';');
            }
            fclose($o);
        }, 'origen-fitxatges-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
