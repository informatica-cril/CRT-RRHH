<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SenseUbicacioNota;
use App\Models\User;
use App\Models\WorkLog;
use App\Models\WorkLogModification;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Fitxatges sense ubicació, per persona. Cada marca feta sense GPS deixa una traça «registre_manual» a
 * work_log_modifications (EIPD §6.4) que no s'esborra amb la purga de coordenades: es compta d'aquí.
 * Només informa: no toca cap fitxatge. Serveix per veure qui ho fa molt més que la resta.
 */
class SenseUbicacioController extends Controller
{
    private function rang(Request $request): array
    {
        $data = $request->validate(['des' => 'nullable|date_format:Y-m-d', 'fins' => 'nullable|date_format:Y-m-d']);
        $fins = $data['fins'] ?? now('Europe/Madrid')->toDateString();
        $des = $data['des'] ?? Carbon::parse($fins)->subMonths(3)->addDay()->toDateString();

        return [$des, $fins];
    }

    /** Marques sense ubicació del període: [work_log_id, user_id, date, comment, created_at]. */
    private function marques(string $des, string $fins, ?int $userId = null)
    {
        return WorkLogModification::query()
            ->join('work_logs', 'work_logs.id', '=', 'work_log_modifications.work_log_id')
            ->where('work_log_modifications.action', 'registre_manual')
            ->whereDate('work_logs.date', '>=', $des)->whereDate('work_logs.date', '<=', $fins)
            ->when($userId, fn ($q) => $q->where('work_logs.user_id', $userId))
            ->get(['work_log_modifications.work_log_id', 'work_logs.user_id', 'work_logs.date', 'work_logs.status',
                'work_logs.start_time', 'work_logs.end_time',
                'work_log_modifications.comment', 'work_log_modifications.created_at']);
    }

    /** Sense GPS «per senyal» (l'app ho anotava sola) o amb justificació escrita per la persona. */
    private static function esAutomatica(?string $comentari): bool
    {
        return str_contains((string) $comentari, 'anotació automàtica');
    }

    /**
     * Causa i estat del permís de cada marca, de la traça d'auditoria del fitxatge (entity_id = work_log_id).
     * Retorna [work_log_id => ['inici' => [causa, permis], 'final' => [causa, permis]]]. Els fitxatges anteriors
     * a l'enregistrament de la causa no hi surten: queden «sense dada».
     */
    private function causes($ids): array
    {
        if (collect($ids)->isEmpty()) return [];
        $res = [];
        AuditLog::whereIn('entity_id', collect($ids)->unique()->values())->where('entity_type', 'work_log')
            ->whereIn('action', ['FITXATGE_ENTRADA', 'FITXATGE_SORTIDA'])->where('ubicacio', false)
            ->orderBy('id')->get(['entity_id', 'action', 'description', 'permis_ubicacio', 'user_agent', 'ip_address'])
            ->each(function ($l) use (&$res) {
                $marca = $l->action === 'FITXATGE_SORTIDA' ? 'final' : 'inici';
                $res[$l->entity_id][$marca] = [self::causa($l->description, $l->permis_ubicacio), $l->permis_ubicacio,
                    $l->dispositiu['resum'] ?? null];
            });

        return $res;
    }

    /** Notes de seguiment per fitxatge, de la més antiga a la més nova. */
    private function notes($ids): array
    {
        if (collect($ids)->isEmpty()) return [];

        return SenseUbicacioNota::with('autor:id,name')->whereIn('work_log_id', collect($ids)->unique()->values())
            ->orderBy('id')->get()->groupBy('work_log_id')->map(fn ($g) => $g->map(fn ($n) => [
                'id' => $n->id, 'autor' => $n->autor->name ?? '—', 'tipus' => $n->tipus, 'causa' => $n->causa,
                'nota' => $n->nota, 'data' => $n->created_at?->timezone('Europe/Madrid')->format('Y-m-d H:i'),
            ])->values())->all();
    }

    /**
     * Resum global per a Gerència/RRHH: de tots els fitxatges de domiciliària del període, quants
     * porten alguna coordenada (bona o dolenta) a l'entrada i a la sortida, i quants no en porten cap.
     */
    public function resum(Request $request)
    {
        [$des, $fins] = $this->rang($request);
        $workTypes = ['DOMICILIARIA', 'DOMICILIARIA_VALLES', 'DOMICILIARIA_AMBULATORIA'];
        $ids = User::whereIn('work_type', $workTypes)->pluck('id');

        $logs = WorkLog::whereIn('user_id', $ids)
            ->whereNotNull('end_time')
            ->whereDate('date', '>=', $des)->whereDate('date', '<=', $fins)
            ->get(['start_location_lat', 'end_location_lat']);

        $total = $logs->count();
        $ambEntrada = $logs->filter(fn ($l) => $l->start_location_lat !== null)->count();
        $ambSortida = $logs->filter(fn ($l) => $l->end_location_lat !== null)->count();

        return response()->json([
            'des' => $des, 'fins' => $fins, 'total' => $total,
            'entrada_amb_ubicacio' => $ambEntrada,
            'entrada_pct' => $total ? round($ambEntrada * 100 / $total) : 0,
            'sortida_amb_ubicacio' => $ambSortida,
            'sortida_pct' => $total ? round($ambSortida * 100 / $total) : 0,
        ]);
    }

    /** Tot el que se sap d'un fitxatge sense ubicació (causa i permís de cada marca + notes), per a la fitxa del fitxatge. */
    public function fitxatge(WorkLog $workLog)
    {
        $marques = WorkLogModification::where('work_log_id', $workLog->id)->where('action', 'registre_manual')->get(['comment']);
        $causes = $this->causes([$workLog->id])[$workLog->id] ?? [];
        $notes = $this->notes([$workLog->id])[$workLog->id] ?? [];

        // Origen de cada marca (centre, dispositiu, ubicació i permís), de la mateixa auditoria. Sense IP ni coordenades.
        $origen = AuditLog::where('entity_type', 'work_log')->where('entity_id', $workLog->id)
            ->whereIn('action', ['FITXATGE_ENTRADA', 'FITXATGE_SORTIDA'])->orderBy('id')->get()
            ->map(fn ($l) => [
                'marca' => $l->action === 'FITXATGE_SORTIDA' ? 'final' : 'inici',
                'hora' => $l->created_at?->timezone('Europe/Madrid')->format('H:i'),
                'centre' => $l->centre, 'dispositiu' => $l->dispositiu['resum'] ?? null,
                'empresa' => $l->dispositiu_empresa, 'ubicacio' => $l->ubicacio, 'permis' => $l->permis_ubicacio,
                'per_gestio' => str_contains((string) $l->description, 'fet per gestió'),
            ])->values();

        return response()->json([
            'origen' => $origen,
            'sense_ubicacio' => $marques->isNotEmpty() || ! empty($causes),
            'marques' => collect(['inici', 'final'])->filter(fn ($k) => isset($causes[$k]) || $marques->contains(fn ($m) => self::marca($m->comment) === $k))
                ->map(fn ($k) => ['marca' => $k, 'causa' => $causes[$k][0] ?? null, 'permis' => $causes[$k][1] ?? null,
                    'automatica' => $marques->contains(fn ($m) => self::marca($m->comment) === $k && self::esAutomatica($m->comment))])->values(),
            'notes' => $notes,
        ]);
    }

    public function novaNota(Request $request)
    {
        $d = $request->validate([
            'work_log_id' => 'required|integer|exists:work_logs,id',
            'tipus' => 'nullable|in:trucada,missatge,presencial,altre',
            'causa' => 'nullable|in:apagada,error,denegat,altre',
            'nota' => 'required|string|min:3|max:1000',
        ]);
        $n = SenseUbicacioNota::create([
            'work_log_id' => $d['work_log_id'], 'autor_id' => $request->user()->id,
            'tipus' => $d['tipus'] ?? 'altre', 'causa' => $d['causa'] ?? null, 'nota' => trim($d['nota']),
        ]);

        return response()->json($this->notes([$n->work_log_id])[$n->work_log_id] ?? [], 201);
    }

    /** denegat = permís refusat; senyal = permís concedit però el dispositiu no dona posició (apagat, sense senyal, error). */
    public static function causa(?string $descripcio, ?string $permis): ?string
    {
        if ($permis === 'denied' || str_contains((string) $descripcio, 'denegada')) return 'denegat';
        if (str_contains((string) $descripcio, 'no s\'ha pogut obtenir')) return 'senyal';

        return null;
    }

    public function index(Request $request)
    {
        [$des, $fins] = $this->rang($request);
        $marques = $this->marques($des, $fins)->groupBy('user_id');
        if ($marques->isEmpty()) {
            return response()->json(['des' => $des, 'fins' => $fins, 'persones' => []]);
        }
        $totals = WorkLog::whereIn('user_id', $marques->keys())->where('status', '!=', 'rejected')
            ->whereDate('date', '>=', $des)->whereDate('date', '<=', $fins)
            ->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');
        $noms = User::whereIn('id', $marques->keys())->get(['id', 'name', 'work_type'])->keyBy('id');
        $causes = $this->causes($marques->flatten(1)->pluck('work_log_id'));

        $persones = $marques->map(function ($m, $uid) use ($totals, $noms, $causes) {
            // Per fitxatge: si alguna marca va ser per permís denegat compta com a «denegat»; la resta amb causa, com a «senyal».
            $perCausa = $m->groupBy('work_log_id')->map(function ($g) use ($causes) {
                $c = collect($causes[$g->first()->work_log_id] ?? [])->pluck(0)->filter();

                return $c->contains('denegat') ? 'denegat' : ($c->contains('senyal') ? 'senyal' : null);
            });
            $fitxatges = $m->pluck('work_log_id')->unique()->count();
            $total = max((int) ($totals[$uid] ?? 0), $fitxatges);
            // Un fitxatge per estat (status de work_logs), no per marca: és el que hi ha per revisar de debò.
            $perFitxatge = $m->groupBy('work_log_id')->map(fn ($g) => $g->first()->status);
            $pendents = $perFitxatge->filter(fn ($s) => $s === 'pending')->count();
            $aprovats = $perFitxatge->filter(fn ($s) => $s === 'approved')->count();
            $rebutjats = $perFitxatge->filter(fn ($s) => $s === 'rejected')->count();

            // Des de quins dispositius s'ha fitxat amb el permís denegat (un cop per fitxatge i dispositiu).
            $dispositius = $m->pluck('work_log_id')->unique()
                ->flatMap(fn ($id) => collect($causes[$id] ?? [])->where(0, 'denegat')
                    ->map(fn ($c) => ['nom' => $c[2] ?: 'Dispositiu no registrat', 'empresa' => null])->unique()->values())
                ->groupBy(fn ($d) => $d['nom'] . '|' . json_encode($d['empresa']))
                ->map(fn ($g) => $g->first() + ['vegades' => $g->count()])
                ->sortByDesc('vegades')->values();

            return [
                'dispositius_denegat' => $dispositius,
                'user_id' => (int) $uid, 'name' => $noms[$uid]->name ?? '—', 'work_type' => $noms[$uid]->work_type ?? null,
                'marques' => $m->count(),
                'automatiques' => $m->filter(fn ($x) => self::esAutomatica($x->comment))->count(),
                // En fitxatges (no en marques): «sense motiu» si alguna marca d'aquell dia no en té.
                'fitxatges_sense_motiu' => $m->groupBy('work_log_id')->filter(fn ($g) => $g->contains(fn ($x) => self::esAutomatica($x->comment)))->count(),
                'fitxatges_sense' => $fitxatges, 'fitxatges_total' => $total,
                'pct' => $total ? round($fitxatges * 100 / $total) : 0,
                'pendents' => $pendents, 'aprovats' => $aprovats, 'rebutjats' => $rebutjats,
                'causa_denegat' => $perCausa->filter(fn ($c) => $c === 'denegat')->count(),
                'causa_senyal' => $perCausa->filter(fn ($c) => $c === 'senyal')->count(),
                'causa_desconeguda' => $perCausa->filter(fn ($c) => $c === null)->count(),
            ];
            // Primer qui té més fitxatges pendents de revisar; a igualtat, el % més alt.
        })->sort(fn ($a, $b) => $b['pendents'] <=> $a['pendents'] ?: $b['pct'] <=> $a['pct'])->values();

        return response()->json(['des' => $des, 'fins' => $fins, 'persones' => $persones]);
    }

    public function detall(Request $request, User $user)
    {
        [$des, $fins] = $this->rang($request);

        $marques = $this->marques($des, $fins, $user->id);
        $causes = $this->causes($marques->pluck('work_log_id'));
        $notes = $this->notes($marques->pluck('work_log_id'));

        return response()->json($marques->sortByDesc('created_at')->values()->map(fn ($m) => [
            'notes' => $notes[$m->work_log_id] ?? [],
            'work_log_id' => $m->work_log_id,
            'date' => substr((string) $m->date, 0, 10),
            'status' => $m->status,
            'automatica' => self::esAutomatica($m->comment),
            'text' => $m->comment,
            'marca' => self::marca($m->comment),
            'motiu' => self::motiu($m->comment),
            'causa' => ($causes[$m->work_log_id][self::marca($m->comment)] ?? [null, null])[0],
            'permis' => ($causes[$m->work_log_id][self::marca($m->comment)] ?? [null, null])[1],
            'inici' => $m->start_time ? substr((string) $m->start_time, 11, 5) : null,
            'final' => $m->end_time ? substr((string) $m->end_time, 11, 5) : null,
        ]));
    }

    /** «inici», «final» o el context que hi hagi entre parèntesis (pausa…). */
    private static function marca(?string $c): string
    {
        if (preg_match('/^Registre manual sense GPS \(([^)]*)\)/u', (string) $c, $x)) {
            return str_starts_with($x[1], 'inici') ? 'inici' : (str_starts_with($x[1], 'final') ? 'final' : $x[1]);
        }

        return '';
    }

    /** El que ha escrit la persona (sense «Registre manual…» ni el text de l'anotació automàtica). */
    private static function motiu(?string $c): string
    {
        return trim((string) preg_replace('/^Registre manual sense GPS \([^)]*\):\s*/u', '', (string) $c));
    }
}
