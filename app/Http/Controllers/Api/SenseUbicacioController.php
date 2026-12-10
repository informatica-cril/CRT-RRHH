<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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

        $persones = $marques->map(function ($m, $uid) use ($totals, $noms) {
            $fitxatges = $m->pluck('work_log_id')->unique()->count();
            $total = max((int) ($totals[$uid] ?? 0), $fitxatges);
            // Un fitxatge per estat (status de work_logs), no per marca: és el que hi ha per revisar de debò.
            $perFitxatge = $m->groupBy('work_log_id')->map(fn ($g) => $g->first()->status);
            $pendents = $perFitxatge->filter(fn ($s) => $s === 'pending')->count();
            $aprovats = $perFitxatge->filter(fn ($s) => $s === 'approved')->count();
            $rebutjats = $perFitxatge->filter(fn ($s) => $s === 'rejected')->count();

            return [
                'user_id' => (int) $uid, 'name' => $noms[$uid]->name ?? '—', 'work_type' => $noms[$uid]->work_type ?? null,
                'marques' => $m->count(),
                'automatiques' => $m->filter(fn ($x) => self::esAutomatica($x->comment))->count(),
                // En fitxatges (no en marques): «sense motiu» si alguna marca d'aquell dia no en té.
                'fitxatges_sense_motiu' => $m->groupBy('work_log_id')->filter(fn ($g) => $g->contains(fn ($x) => self::esAutomatica($x->comment)))->count(),
                'fitxatges_sense' => $fitxatges, 'fitxatges_total' => $total,
                'pct' => $total ? round($fitxatges * 100 / $total) : 0,
                'pendents' => $pendents, 'aprovats' => $aprovats, 'rebutjats' => $rebutjats,
            ];
            // Primer qui té més fitxatges pendents de revisar; a igualtat, el % més alt.
        })->sort(fn ($a, $b) => $b['pendents'] <=> $a['pendents'] ?: $b['pct'] <=> $a['pct'])->values();

        return response()->json(['des' => $des, 'fins' => $fins, 'persones' => $persones]);
    }

    public function detall(Request $request, User $user)
    {
        [$des, $fins] = $this->rang($request);

        return response()->json($this->marques($des, $fins, $user->id)->sortByDesc('created_at')->values()->map(fn ($m) => [
            'work_log_id' => $m->work_log_id,
            'date' => substr((string) $m->date, 0, 10),
            'status' => $m->status,
            'automatica' => self::esAutomatica($m->comment),
            'text' => $m->comment,
            'marca' => self::marca($m->comment),
            'motiu' => self::motiu($m->comment),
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
