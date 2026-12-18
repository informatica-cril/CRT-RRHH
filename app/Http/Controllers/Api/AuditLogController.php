<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\DispositiuInfo;
use App\Support\FiltreDepartament;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    /** Accions que mereixen una ullada: accessos fallits, segon factor fallit,  */
    public const AVISOS = ['LOGIN_FAILED', 'LOGIN_SENSE_ACCES', '2FA_FAIL', 'GPS_DENEGAT_DISP_CORP', 'DOMI_TOKEN_AVIS'];
    private const FALLITS = ['LOGIN_FAILED', 'LOGIN_SENSE_ACCES', '2FA_FAIL'];

    private function validar(Request $request): void
    {
        $request->validate([
            'desde' => 'nullable|date_format:Y-m-d',
            'fins' => 'nullable|date_format:Y-m-d',
            'user_id' => 'nullable|integer',
            'departament_id' => 'nullable|integer',
            'action' => 'nullable|string|max:80',
            'entity_type' => 'nullable|string|max:80',
            'q' => 'nullable|string|max:100',
            'permis' => 'nullable|in:granted,denied,prompt',
            'centre' => 'nullable|string|max:80',
            'ubicacio' => 'nullable|in:amb,sense',
            'nomes_avisos' => 'nullable|boolean',
        ]);
    }

    /** Filtres comuns al llistat, al resum i a l'exportació (així les xifres sempre quadren). */
    private function filtrada(Request $request)
    {
        $query = AuditLog::with('user:id,name,role,work_type');

        if ($request->filled('user_id')) $query->where('user_id', $request->user_id);
        if ($request->filled('departament_id')) FiltreDepartament::aplica($query, $request->departament_id);
        if ($request->filled('action')) $query->where('action', $request->action);
        if ($request->filled('entity_type')) $query->where('entity_type', $request->entity_type);
        if ($request->filled('desde')) $query->whereDate('created_at', '>=', $request->desde);
        if ($request->filled('fins')) $query->whereDate('created_at', '<=', $request->fins);
        if ($request->filled('centre')) \App\Support\CentreIp::filtra($query, $request->centre);
        if ($request->filled('permis')) $query->where('permis_ubicacio', $request->permis);
        if ($request->filled('ubicacio')) $query->where('ubicacio', $request->ubicacio === 'amb');
        if ($request->boolean('nomes_avisos')) $query->where(fn ($w) => $w->whereIn('action', self::AVISOS)->orWhere('ubicacio', false));
        if ($request->filled('q')) {
            $q = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->q) . '%';
            $query->where(fn ($w) => $w->where('description', 'like', $q)->orWhere('ip_address', 'like', $q)
                ->orWhere('user_agent', 'like', $q)->orWhere('action', 'like', $q)
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $q)));
        }

        return $query;
    }

    /**
     * Paginat perquè es pugui consultar qualsevol període (no només els últims registres): cal
     * poder demostrar qui ha accedit a què en qualsevol data, no només la setmana passada.
     */
    public function index(Request $request)
    {
        $this->validar($request);
        $query = $this->filtrada($request)->orderBy('created_at', 'desc')->orderByDesc('id');

        return response()->json($query->paginate(min((int) $request->input('per_page', 100), 500)));
    }

    /** Xifres del període i filtres actuals: el panell de dalt de l'auditoria. */
    public function resum(Request $request)
    {
        $this->validar($request);
        $base = fn () => $this->filtrada($request)->without('user');

        $perAccio = $base()->reorder()->selectRaw('action, COUNT(*) as n')->groupBy('action')->orderByDesc('n')->limit(8)->get()
            ->map(fn ($r) => ['action' => $r->action, 'n' => (int) $r->n]);
        $perDia = $base()->reorder()->selectRaw('DATE(created_at) as dia, COUNT(*) as n')->groupBy('dia')->orderBy('dia')->limit(92)->get()
            ->map(fn ($r) => ['dia' => (string) $r->dia, 'n' => (int) $r->n]);

        return response()->json([
            'total' => $base()->count(),
            'persones' => $base()->whereNotNull('user_id')->distinct()->count('user_id'),
            'accessos_fallits' => $base()->whereIn('action', self::FALLITS)->count(),
            'sense_ubicacio' => $base()->where('ubicacio', false)->count(),
            'permis_denegat' => $base()->where('permis_ubicacio', 'denied')->count(),
            'amb_ubicacio' => $base()->where('ubicacio', true)->count(),
            'per_accio' => $perAccio,
            'per_dia' => $perDia,
            // Per als desplegables de filtre (de tota la taula, no només del període).
            'accions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'centres' => \App\Support\CentreIp::noms(),
            'departaments' => FiltreDepartament::opcions(),
            'entitats' => AuditLog::query()->whereNotNull('entity_type')->distinct()->orderBy('entity_type')->pluck('entity_type'),
        ]);
    }

    /**
     * CSV amb els mateixos filtres. L'exportació queda a l'auditoria (qui la fa i amb quin criteri):
     * és una descàrrega massiva de dades personals (IP, dispositiu), només per a admin.
     */
    public function export(Request $request)
    {
        $this->validar($request);
        $query = $this->filtrada($request)->with('user.departments')->orderBy('created_at', 'desc')->orderByDesc('id');
        $max = 50000;

        try {
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => 'EXPORT_AUDITORIA', 'entity_type' => 'audit_logs',
                'description' => 'Exportació CSV de l\'auditoria (filtres: ' . (json_encode($request->only(['desde', 'fins', 'user_id', 'departament_id', 'action', 'entity_type', 'q', 'centre', 'ubicacio', 'nomes_avisos']), JSON_UNESCAPED_UNICODE)) . ')',
                'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 500),
            ]);
        } catch (\Throwable $e) { /* la traça no bloqueja */ }

        $neteja = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;

        return response()->streamDownload(function () use ($query, $max, $neteja) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, ['Data', 'Persona', 'Acció', 'Entitat', 'Detall', 'Ubicació', 'IP', 'Centre', 'Marca', 'Model', 'Navegador', 'Sistema', 'Departament'], ';');
            $n = 0;
            foreach ($query->lazyById(1000, 'id') as $l) {
                if (++$n > $max) break;
                $d = DispositiuInfo::analitza($l->user_agent);
                fputcsv($o, array_map($neteja, [
                    $l->created_at?->format('Y-m-d H:i:s'), $l->user?->name ?? 'Sistema', $l->action, $l->entity_type, $l->description, $l->ubicacio === null ? '' : ($l->ubicacio ? 'amb' : 'sense'), $l->ip_address, $l->centre,
                    $d['marca'], $d['model'], $d['navegador'], $d['so'],
                    FiltreDepartament::text($l->user),
                ]), ';');
            }
            fclose($o);
        }, 'auditoria-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'action' => 'required|string',
            'entity_type' => 'nullable|string',
            'entity_id' => 'nullable|integer',
            'description' => 'nullable|string',
        ]);

        $data['ip_address'] = $request->ip();
        $data['user_agent'] = $request->userAgent();

        return response()->json(AuditLog::create($data), 201);
    }
}
