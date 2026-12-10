<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\WorkLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/v1/work-logs/aprova-seleccionats { ids: [...] }
 *
 * Aprovar d'un en un recarregava tota la llista a cada clic: amb centenars de pendents, RRHH no se'n
 * sortia. Aquí es fa el mateix que el botó «Aprovar» (estat aprovat i, si hi havia hores descomptades
 * per fora de zona, es recuperen), per a una selecció, en una sola transacció i amb constància al
 * historial de cada fitxatge. Només es toquen els que encara són pendents.
 *
 * { extra: 'accepta' | 'denega', motiu? } (només RRHH i admin): la mateixa decisió resol també les hores de
 * més sense autoritzar. Sense «extra», com sempre: les hores de més queden pendents. Si les d'un fitxatge
 * no es poden acceptar (p. ex. un topall legal), aquell fitxatge no es toca i es diu el motiu.
 */
class WorkLogBulkController extends Controller
{
    public function aprova(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array|min:1|max:1000',
            'ids.*' => 'integer',
            'extra' => 'nullable|in:accepta,denega',
            'motiu' => 'nullable|string|max:500',
        ]);
        $autor = $request->user();
        $ara = now();
        $extra = $data['extra'] ?? null;
        if ($extra && ! in_array($autor->role, ['admin', 'hr'], true)) {
            return response()->json(['message' => 'Les hores de més només les poden decidir RRHH i administració.'], 403);
        }

        $noAprovats = [];
        $aprovats = DB::transaction(function () use ($data, $autor, $ara, $extra, $request, &$noAprovats) {
            $logs = WorkLog::whereIn('id', $data['ids'])->where('status', 'pending')->lockForUpdate()->get();
            $fets = 0;
            foreach ($logs as $l) {
                if ($extra && $l->getRawOriginal('end_time') && (float) $l->extra_hours_unauthorized > 0) {
                    // Abans d'aprovar: el temps denegat queda marcat i l'aprovació de trams ja no el toca.
                    $error = $this->resolHoresDeMes($request, $l, $extra, $data['motiu'] ?? null);
                    if ($error !== null) {
                        $noAprovats[] = ['id' => $l->id, 'motiu' => $error];
                        continue;
                    }
                    $l->refresh();
                }
                $fets++;
                $canvis = ['status' => 'approved'];
                if ($l->hour_status === 'out_of_area' || (float) $l->hours_out_of_area > 0) {
                    $canvis += $l->canvisRestauraForaZona();
                }
                $l->forceFill($canvis)->save();
                $trams = $l->aprovaTramsPendents($autor->id);
                if ($trams) $canvis['trams_aprovats'] = $trams;
                DB::table('work_log_modifications')->insert([
                    'work_log_id' => $l->id, 'user_id' => $autor->id, 'action' => 'approved',
                    'old_values' => json_encode(['status' => 'pending']), 'new_values' => json_encode($canvis),
                    'comment' => 'Aprovació conjunta des de la llista de registres', 'created_at' => $ara, 'updated_at' => $ara,
                ]);
            }
            return $fets;
        });

        try {
            AuditLog::create([
                'user_id' => $autor->id, 'action' => 'APPROVE_WORKLOG', 'entity_type' => 'work_log',
                'description' => "Aprovació conjunta de {$aprovats} fitxatges",
                'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'aprovats' => $aprovats,
            // Els que no eren pendents (algú ja els havia resolt) no es toquen i es diu.
            'omesos'   => count(array_unique($data['ids'])) - $aprovats - count($noAprovats),
            // Pendents que s'han deixat com estaven perquè les hores de més no s'han pogut resoldre.
            'no_aprovats' => $noAprovats,
        ]);
    }

    /** El mateix que els botons d'hores de més d'un fitxatge. Retorna null si ha anat bé, o el motiu. */
    private function resolHoresDeMes(Request $request, WorkLog $log, string $decisio, ?string $motiu): ?string
    {
        $peticio = Request::create($request->path(), 'POST', ['motiu' => $motiu]);
        $peticio->setUserResolver($request->getUserResolver());
        $metode = $decisio === 'accepta' ? 'acceptaHoresDeMes' : 'denegaHoresDeMes';
        $resposta = app(AuthCodeController::class)->{$metode}($peticio, $log);

        return $resposta->getStatusCode() === 200 ? null : ($resposta->getData(true)['message'] ?? "No s'han pogut resoldre les hores de més.");
    }

    /**
     * POST /api/v1/work-logs/rebutja-seleccionats { ids: [...], motiu }
     *
     * El mateix que el botó «Rebutjar» de cada fila (estat rebutjat amb el motiu), per a una selecció.
     * Només es toquen els pendents. El rebuig de trams concrets continua passant per l'audiència
     * prèvia del detall (WorkLogSegmentController::reject): aquí no es toca cap tram.
     */
    public function rebutja(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array|min:1|max:1000',
            'ids.*' => 'integer',
            'motiu' => 'required|string|min:5|max:1000',
        ]);
        $autor = $request->user();
        $ara = now();
        $motiu = trim($data['motiu']);

        $rebutjats = DB::transaction(function () use ($data, $autor, $ara, $motiu) {
            $logs = WorkLog::whereIn('id', $data['ids'])->where('status', 'pending')->lockForUpdate()->get();
            foreach ($logs as $l) {
                $l->forceFill(['status' => 'rejected', 'rejection_reason' => $motiu])->save();
                DB::table('work_log_modifications')->insert([
                    'work_log_id' => $l->id, 'user_id' => $autor->id, 'action' => 'rejected',
                    'old_values' => json_encode(['status' => 'pending']),
                    'new_values' => json_encode(['status' => 'rejected', 'rejection_reason' => $motiu]),
                    'comment' => 'Rebuig conjunt des de la llista de registres: ' . $motiu, 'created_at' => $ara, 'updated_at' => $ara,
                ]);
            }
            return $logs->count();
        });

        $this->audita($request, 'REJECT_WORKLOG', "Rebuig conjunt de {$rebutjats} fitxatges: {$motiu}");

        return response()->json(['rebutjats' => $rebutjats, 'omesos' => count(array_unique($data['ids'])) - $rebutjats]);
    }

    /**
     * POST /api/v1/work-logs/reobre-seleccionats { ids: [...], motiu }
     *
     * «Tornar a revisar» per a una selecció (RRHH i admin): els fitxatges ja resolts tornen a pendent.
     * Com WorkLogReobrirController::fitxatge, no s'esborra res: la decisió anterior i el motiu
     * queden a la traçabilitat. Els que ja eren pendents no es toquen.
     */
    public function reobre(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array|min:1|max:1000',
            'ids.*' => 'integer',
            'motiu' => 'required|string|min:10|max:1000',
        ]);
        $autor = $request->user();
        $ara = now();
        $motiu = trim($data['motiu']);

        $reoberts = DB::transaction(function () use ($data, $autor, $ara, $motiu) {
            $logs = WorkLog::whereIn('id', $data['ids'])->where('status', '!=', 'pending')->lockForUpdate()->get();
            foreach ($logs as $l) {
                $abans = $l->status;
                $l->forceFill(['status' => 'pending'])->save();
                DB::table('work_log_modifications')->insert([
                    'work_log_id' => $l->id, 'user_id' => $autor->id, 'action' => 'modified',
                    'old_values' => json_encode(['status' => $abans]), 'new_values' => json_encode(['status' => 'pending']),
                    'comment' => 'Fitxatge reobert per revisar de nou: ' . $motiu, 'created_at' => $ara, 'updated_at' => $ara,
                ]);
            }
            return $logs->count();
        });

        $this->audita($request, 'REOPEN_WORKLOG', "Revisió de nou conjunta de {$reoberts} fitxatges: {$motiu}");

        return response()->json(['reoberts' => $reoberts, 'omesos' => count(array_unique($data['ids'])) - $reoberts]);
    }

    /** Constància a audit_logs. Mai pot fer caure l'operació. */
    private function audita(Request $request, string $accio, string $descripcio): void
    {
        try {
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => $accio, 'entity_type' => 'work_log',
                'description' => $descripcio,
                'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
