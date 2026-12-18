<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AuthorizesOwnership;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWorkLogRequest;
use App\Http\Requests\UpdateWorkLogRequest;
use App\Models\WorkLog;
use App\Services\WorkLogService;
use App\Support\SecondFactor;
use Carbon\Carbon;
use Illuminate\Http\Request;

class WorkLogController extends Controller
{
    use AuthorizesOwnership;

    public function __construct(protected WorkLogService $workLogs)
    {
    }

    public function index(Request $request)
    {
        $this->logLocationAccess($request, 'Consulta del llistat de fichatges');

        // Amb ?mes=AAAA-MM es torna el mes sencer: amb l'històric importat, els 500 últims
        // ja no arriben més enllà de les últimes setmanes i els mesos anteriors sortien buits.
        // Sense el paràmetre, igual que sempre (l'app mòbil publicada no l'envia).
        $mes = (string) $request->query('mes', '');
        $perMes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) === 1;

        // Limitar a los últimos 500 registros para evitar respuestas enormes
        // y seleccionar solo las columnas necesarias de la relación user.
        // MINIMITZACIÓ (EIPD §6.3): el llistat MAI inclou coordenades — només el
        // detall, i sota les condicions de coordsVisibles().
        $logs = WorkLog::with('user:id,name')
                // Temps fet fora de l'horari que encara no s'ha resolt (no compta a l'efectiu):
                // la llista el mostra perquè no quedi amagat.
                ->withSum(['segments as minuts_fora_horari_pendents' => fn ($q) => $q
                    ->where('in_schedule', false)->where('status', 'pending')->where('no_computa', false)], 'duration_minutes')
                // Temps de més denegat i la justificació que n'ha donat la persona (camps nous: l'app mòbil els ignora).
                ->withSum(['segments as minuts_denegats' => fn ($q) => $q->where('no_computa', true)], 'duration_minutes')
                ->with('justificacioExtra')
                // Trossos fora de zona encara per revisar (la llista els marca en vermell) i el temps dins d'horari
                // que per això encara no compta: així «0min» no sembla que no hagi treballat.
                ->withCount(['segments as trams_fora_zona_pendents' => fn ($q) => $q
                    ->where('in_zone', false)->where('status', 'pending')])
                ->withSum(['segments as minuts_fora_zona_pendents' => fn ($q) => $q
                    ->where('in_zone', false)->where('status', 'pending')], 'duration_minutes')
                ->withSum(['segments as minuts_dins_horari_pendents' => fn ($q) => $q
                    ->where('in_schedule', true)->where('status', 'pending')], 'duration_minutes')
                ->when($perMes, function ($q) use ($mes) {
                    $ini = \Carbon\Carbon::createFromFormat('Y-m-d', $mes . '-01');
                    $q->whereBetween('date', [$ini->toDateString(), $ini->copy()->endOfMonth()->toDateString()]);
                }, fn ($q) => $q->limit(500))
                ->orderBy('date', 'desc')
                ->get()
                ->each(fn ($w) => $w->makeHidden([
                    'start_location_lat', 'start_location_lng',
                    'end_location_lat', 'end_location_lng',
                ]));

        // Per què un pendent tancat no s'ha aprovat sol (camp nou: l'app mòbil l'ignora). Es calcula
        // a part, amb l'horari carregat, per no posar l'horari ni més dades de la persona al llistat.
        $pendents = $logs->filter(fn ($w) => $w->status === 'pending' && $w->getRawOriginal('end_time'))->pluck('id');
        if ($pendents->isNotEmpty()) {
            $marge = \App\Models\AprovacioAutomaticaSetting::getSettings()->marge_minuts;
            $motius = WorkLog::with('user.workSchedule')->whereIn('id', $pendents)->get()
                ->mapWithKeys(fn ($l) => [$l->id => \App\Services\AprovacioAutomatica::motiu($l, $marge)]);
            $logs->each(function ($w) use ($motius) {
                if ($motius->has($w->id)) $w->setAttribute('motiu_no_auto', $motius[$w->id]);
            });
        }

        // Entrades amb més de 15 minuts de retard (camp nou: l'app mòbil l'ignora).
        // També els aprovats: el filtre «Entrada tard» ha de trobar-los encara que ja s'hagin aprovat sols.
        // Es guarda a la memòria cau per fitxatge i versió (updated_at): un fitxatge passat no es torna a calcular.
        $perCalcular = $logs->filter(fn ($w) => $w->status !== 'rejected');
        $retards = [];
        $falten = [];
        foreach ($perCalcular as $w) {
            $v = \Illuminate\Support\Facades\Cache::get('retard:' . $w->id . ':' . optional($w->updated_at)->timestamp);
            if ($v === null) $falten[] = $w->id;
            elseif ($v > 0) $retards[$w->id] = $v;
        }
        if ($falten) {
            $nous = \App\Services\Retards::de($falten);
            foreach ($perCalcular->whereIn('id', $falten) as $w) {
                $v = $nous[$w->id] ?? 0;
                // Avui encara pot canviar (horari, permís que s'aprova): només unes hores.
                \Illuminate\Support\Facades\Cache::put('retard:' . $w->id . ':' . optional($w->updated_at)->timestamp, $v, now()->addHours(6));
                if ($v > 0) $retards[$w->id] = $v;
            }
        }
        $logs->each(function ($w) use ($retards) {
            if (isset($retards[$w->id])) $w->setAttribute('retard_min', $retards[$w->id]);
        });

        // Per què un fitxatge no porta ubicació: «denegat» (permís refusat al dispositiu) o «senyal» (apagada / sense senyal).
        // De la traça d'auditoria del fitxatge; només l'estat, mai coordenades (camp nou: l'app mòbil l'ignora).
        try {
            $causes = [];
            foreach ($logs->pluck('id')->chunk(1000) as $trosso) {
                \App\Models\AuditLog::whereIn('entity_id', $trosso)->where('entity_type', 'work_log')
                    ->whereIn('action', ['FITXATGE_ENTRADA', 'FITXATGE_SORTIDA'])->where('ubicacio', false)
                    ->orderBy('id')->get(['entity_id', 'description', 'permis_ubicacio'])
                    ->each(function ($a) use (&$causes) {
                        $c = \App\Http\Controllers\Api\SenseUbicacioController::causa($a->description, $a->permis_ubicacio);
                        // «Denegat» guanya sobre «senyal» si alguna marca va ser per permís refusat.
                        if ($c && ($causes[$a->entity_id] ?? null) !== 'denegat') $causes[$a->entity_id] = $c;
                    });
            }
            $logs->each(function ($w) use ($causes) {
                if (isset($causes[$w->id])) $w->setAttribute('ubicacio_causa', $causes[$w->id]);
            });
        } catch (\Throwable $e) {
            // informatiu: no pot fer fallar el llistat
        }

        // Jornades obertes d'altres dies: si la persona ja ha declarat l'hora de sortida, es diu (camp nou: l'app mòbil
        // l'ignora). Passen de «sense sortida» a «sortida declarada per aplicar».
        $obertes = $logs->filter(fn ($w) => ! $w->getRawOriginal('end_time') && $w->status !== 'rejected'
            && substr((string) $w->getRawOriginal('date'), 0, 10) < now('Europe/Madrid')->toDateString());
        if ($obertes->isNotEmpty()) {
            $logs->each(function ($w) use ($obertes) {
                if ($obertes->contains("id", $w->id)) {
                    $w->setAttribute('declaracio_sortida', \App\Http\Controllers\Api\WorkLogSenseSortidaController::declaracio($w));
                }
            });
        }

        // Saldo de minuts: el moviment de cada fitxatge (camp nou: l'app mòbil l'ignora; no hi és si no està actiu).
        if (\App\Services\SaldoMinuts::activa() && $logs->isNotEmpty()) {
            $apunts = \App\Models\SaldoMinutsApunt::whereIn('work_log_id', $logs->pluck('id'))->get()->keyBy('work_log_id');
            $logs->each(function ($w) use ($apunts) {
                if ($apunts->has($w->id)) {
                    $w->setAttribute('saldo_minuts', $apunts[$w->id]->only(['entrada_delta', 'sortida_delta', 'delta_aplicat', 'excedent', 'saldo_despres']));
                }
            });
        }

        return response()->json($logs);
    }

    /**
     * Registra qui i quan accedeix a dades d'ubicació (log d'accessos exigit per la EIPD).
     */
    private function logLocationAccess(Request $request, string $desc): void
    {
        $user = $request->user();
        if (! $user) {
            return;
        }
        try {
            \App\Models\AuditLog::create([
                'user_id' => $user->id,
                'action' => 'ACCESS_LOCATION_DATA',
                'entity_type' => 'geolocation',
                'description' => $desc,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
            ]);
        } catch (\Throwable $e) {
            // no bloquejar la consulta si falla el log
        }
    }

    public function store(StoreWorkLogRequest $request)
    {
        $data = $request->validated();
        // AUTORITZACIÓ: es fitxa per a si mateix (o staff). El pont de domi actua
        // EN NOM del treballador (user resolver = worker), així que també passa.
        $this->ensureOwnerOrStaff($request, $data['user_id']);
        // DISPOSITIU CORPORATIU (Hexnode) amb GPS DENEGAT: bloquejat — la ubicació no
        // es pot desactivar en un dispositiu d'empresa (anomalia registrada en auditoria)
        if (empty($data['start_location_lat'])
            && ($data['gps_error'] ?? null) === 'denied'
            && SecondFactor::esDispositiuCorporatiu($data['disp'] ?? null)) {
            try {
                \App\Models\AuditLog::create([
                    'user_id' => $request->user()?->id, 'action' => 'GPS_DENEGAT_DISP_CORP',
                    'entity_type' => 'work_log',
                    'description' => 'ANOMALIA: intent de fichatge amb GPS denegat en dispositiu corporatiu',
                    'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 500),
                ]);
            } catch (\Throwable $e) {
            }
            abort(403, 'Aquest és un dispositiu d\'empresa: la ubicació és obligatòria i no es pot desactivar. Reactiva-la o contacta amb coordinació.');
        }
        $ubicacioEntrada = ! empty($data['start_location_lat']);
        $gpsErrorEntrada = $data['gps_error'] ?? null;
        unset($data['via_domi'], $data['disp'], $data['gps_error']);

        // Registre manual amb justificació (sense GPS): la justificació es traça com a
        // modificació, mai dins del work_log (EIPD §6.4). El registre MAI es bloqueja.
        $justificacio = $data['justificacio'] ?? '';
        unset($data['justificacio']);

        $now = $this->workLogs->getAccurateTime();
        // Hora de Madrid directa (sense convertir a UTC): perque qualsevol consulta
        // directa a BD (auditoria, inspeccio de treball) sigui llegible tal qual,
        // conveni consistent amb created_at/updated_at.
        $data['start_time'] = $now->toDateTimeString();
        $data['date'] = $now->toDateString();

        // Cap jornada oberta duplicada el mateix dia. Dues peticions gairebé alhora (doble toc, reintent per
        // mala cobertura) passaven totes dues la comprovació i creaven dues jornades: ara es bloqueja la fila
        // de la persona fins que la primera acaba i la segona ja troba la jornada oberta.
        [$log, $creat] = \Illuminate\Support\Facades\DB::transaction(function () use ($data) {
            \App\Models\User::whereKey($data['user_id'])->lockForUpdate()->first();
            $existing = WorkLog::where('user_id', $data['user_id'])
                ->whereDate('date', $data['date'])
                ->whereNull('end_time')
                ->first();
            if ($existing) {
                return [$existing, false];
            }

            return [WorkLog::create($data), true];
        });
        if (! $creat) {
            return response()->json($log, 200);
        }
        \App\Services\UbicacioFitxatge::anota($request, (int) $log->user_id, 'ENTRADA', $ubicacioEntrada, $gpsErrorEntrada, trim($justificacio) !== '', (int) $log->id);
        if (trim($justificacio) !== '') {
            try {
                \App\Models\WorkLogModification::create([
                    'work_log_id' => $log->id,
                    'user_id' => $log->user_id,
                    'action' => 'registre_manual',
                    'new_values' => ['context' => 'inici de jornada', 'justificacio' => $justificacio],
                    'comment' => "Registre manual sense GPS (inici de jornada): {$justificacio}",
                ]);
            } catch (\Throwable $e) {
                // la traça no pot bloquejar el registre
            }
        }

        return response()->json($log, 201);
    }

    /**
     * GET /api/v1/work-logs/pendents-per-mes → [{ mes: 'AAAA-MM', n }]
     * El comptador del menú suma els pendents de tots els mesos, però Registres en mostra un sol
     * mes: així la pantalla pot dir on són sense haver d'anar obrint mes a mes. El mes es llegeix
     * del text de la data (hora de Madrid sense zona) i es compta aquí per ser igual a MySQL i SQLite.
     */
    public function pendentsPerMes()
    {
        return response()->json(
            // Només els que ja tenen sortida: són els que es poden aprovar. Els oberts (encara treballant o amb
            // la sortida per declarar) tenen la seva pròpia llista i feien semblar que hi havia feina per revisar.
            WorkLog::where('status', 'pending')->whereNotNull('end_time')->get(['date'])
                ->countBy(fn ($l) => substr((string) $l->getRawOriginal('date'), 0, 7))
                ->map(fn ($n, $mes) => ['mes' => $mes, 'n' => $n])
                ->sortKeysDesc()->values()
        );
    }

    public function byUser($userId)
    {
        // Limitar a los últimos 200 registros del usuario para evitar respuestas enormes.
        return response()->json(
            WorkLog::where('user_id', $userId)
                ->withSum(['segments as minuts_denegats' => fn ($q) => $q->where('no_computa', true)], 'duration_minutes')
                ->with('justificacioExtra')
                ->orderBy('date', 'desc')
                ->limit(200)
                ->get()
        );
    }

    public function update(UpdateWorkLogRequest $request, WorkLog $workLog)
    {
        $this->ensureOwnerOrStaff($request, $workLog->user_id);
        $data = $request->validated();
        if (empty($data['end_location_lat'])
            && ($data['gps_error'] ?? null) === 'denied'
            && SecondFactor::esDispositiuCorporatiu($data['disp'] ?? null)) {
            abort(403, 'Aquest és un dispositiu d\'empresa: la ubicació és obligatòria i no es pot desactivar.');
        }
        $justificacio = trim((string) ($data['justificacio'] ?? ''));
        $ubicacioSortida = ! empty($data['end_location_lat']);
        $gpsErrorSortida = $data['gps_error'] ?? null;
        unset($data['justificacio'], $data['disp'], $data['gps_error']);

        // El titular només pot fitxar la sortida de la jornada oberta i bescanviar un codi
        // d'hores extra; aprovar, rebutjar o tocar hores d'una jornada tancada és cosa de
        // gestió. Tornar a enviar la sortida (p. ex. un reintent de l'app) no la mou.
        if (! $request->user()?->isStaff()) {
            $tancant = array_key_exists('end_time', $data) && ! $workLog->getRawOriginal('end_time');
            if (! $tancant) {
                $data = array_intersect_key($data, array_flip(['authorized_extra_code', 'extra_hours_authorized', 'extra_hours_unauthorized']));
            }
            unset($data['rejection_reason']);
            if (($data['status'] ?? 'pending') !== 'pending') {
                unset($data['status']);
            }
        }

        // Aprovar donant per bones les hores fora de zona: les versions publicades de l'app
        // envien total_hours_worked + hours_out_of_area, i com que total_hours_worked ja són
        // les brutes, les duplicaven. Les hores les calcula el servidor.
        if (($data['status'] ?? null) === 'approved' && ! array_key_exists('end_time', $data)
            && array_key_exists('hours_out_of_area', $data) && (float) $data['hours_out_of_area'] === 0.0
            && $workLog->getRawOriginal('end_time')) {
            $data = array_merge($data, $workLog->canvisRestauraForaZona());
        }

        // If clocking out, override end_time and recalculate hours server-side
        // (client clock may lag behind NTP, causing totalHours to be 0 or negative)
        $tancantAra = ! $workLog->getRawOriginal('end_time');
        if (array_key_exists('end_time', $data) && $data['end_time'] !== null) {
            $endNow = $this->workLogs->getAccurateTime();
            // En tancar, la jornada deixa d'estar «en curs» encara que qui tanca no enviï
            // hour_status (el pont de domi no l'envia).
            if (($data['hour_status'] ?? $workLog->hour_status) === 'in_progress') {
                $data['hour_status'] = 'ok';
            }
            // Hora de Madrid directa (mateix conveni que start_time, veure store()).
            $data['end_time'] = $endNow->toDateTimeString();

            $startRaw = $workLog->getRawOriginal('start_time');
            if ($startRaw) {
                $startLocal = Carbon::parse($startRaw, 'Europe/Madrid');
                $serverHours = round($startLocal->diffInSeconds($endNow) / 3600, 4);
                $hoursOutOfArea = round(floatval($data['hours_out_of_area'] ?? $workLog->hours_out_of_area ?? 0), 4);
                $data['total_hours_worked'] = $serverHours;
                $data['hours_worked']       = round(max(0, $serverHours - $hoursOutOfArea), 4);

                // Les hores de més també les calcula el servidor: l'app les treia del rellotge del
                // dispositiu i de la plantilla setmanal, sense mirar els dies canviats al quadrant.
                // Només en tancar i si l'app les envia (el pont de domi no n'envia).
                if ($tancantAra && array_key_exists('extra_hours_unauthorized', $data)) {
                    $extra = $this->workLogs->horesDeMes(
                        $workLog->user, $startLocal, $endNow,
                        $serverHours - $hoursOutOfArea - floatval($data['extra_hours_authorized'] ?? 0),
                    );
                    $data['extra_hours_unauthorized'] = $extra;
                    if (in_array($data['hour_status'] ?? null, ['ok', 'extra'], true)) {
                        $data['hour_status'] = $extra > 0 ? 'extra' : 'ok';
                    }
                }

                // Calcular horas complementarias en minutos
                $data['complementary_minutes'] = intval(round(max(0, $serverHours - 8) * 60));

                // Verificar si requiere pausa obligatoria
                $breakSettings = \App\Models\BreakSetting::getSettings();
                if ($breakSettings->enabled && $serverHours > $breakSettings->threshold_hours) {
                    $data['break_required'] = true;
                    // Una pausa feta, omesa o en curs no torna a "pendent" en fitxar la sortida
                    // (la en curs la tanca la tasca worklogs:pausa-automatica a l'hora de sortida).
                    if (! in_array($workLog->break_status, ['active', 'completed', 'skipped'], true)) {
                        $data['break_status'] = 'pending';
                    }
                }
            }

            // Mode de verificació (detecció prèvia de domi; RRHH és autònom):
            // A = domi online (verificació de domicili), B = domi offline (validació per zona).
            // Si la jornada JA té hitos de domi (mode A i categorització posades pel
            // flux d'hitos), el tancament NO les trepitja: els hitos són l'evidència.
            if ($workLog->verification_mode !== 'A') {
                $mode = \App\Services\DomiClient::verificationMode();
                $data['verification_mode'] = $mode;
                $data['home_verification'] = $mode === 'A' ? 'pendent' : 'no_disponible';
            }

            // Bandera fora de quadrant: dia sense horari actiu I sense hores complementàries
            // autoritzades per codi vigent (les complementàries SÍ són horari permès).
            $data['out_of_schedule'] = ! $this->workLogs->isScheduledDay($workLog->user, $endNow)
                && ! $this->workLogs->hasActiveAuthCode($workLog->user, $endNow);
        }

        $aprovant = ($data['status'] ?? null) === 'approved' && $workLog->status !== 'approved';
        $workLog->update($data);
        // La sortida queda a l'auditoria amb la ubicació (només el moment de tancar la jornada).
        if ($tancantAra && array_key_exists('end_time', $data) && $data['end_time'] !== null) {
            \App\Services\UbicacioFitxatge::anota($request, (int) $workLog->user_id, 'SORTIDA', $ubicacioSortida, $gpsErrorSortida, $justificacio !== '', (int) $workLog->id);
        }
        // Aprovar el fitxatge des de gestió aprova també els trams pendents (com l'aprovació conjunta).
        if ($aprovant && $request->user()?->isStaff()) {
            $workLog->aprovaTramsPendents($request->user()->id);
        }

        if ($justificacio !== '') {
            try {
                \App\Models\WorkLogModification::create([
                    'work_log_id' => $workLog->id,
                    'user_id' => $workLog->user_id,
                    'action' => 'registre_manual',
                    'new_values' => ['context' => 'final de jornada', 'justificacio' => $justificacio],
                    'comment' => "Registre manual sense GPS (final de jornada): {$justificacio}",
                ]);
            } catch (\Throwable $e) {
            }
        }

        // Segmentación automática al cerrar fichaje
        if (array_key_exists('end_time', $data) && $data['end_time'] !== null && !$workLog->segmented) {
            $this->workLogs->segmentWorkLog($workLog, $request->user());
            // Quan la persona fitxa la sortida amb temps fora d'horari, se li demana que el justifiqui.
            // La sortida ja és desada: això no pot impedir mai fitxar.
            if ($tancantAra && (int) $request->user()?->id === (int) $workLog->user_id) {
                try {
                    \App\Services\TempsExtra::demana($workLog->fresh());
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            // Les hores de més autoritzades per a aquell dia s'apliquen soles (sense codi a escriure).
            \App\Services\AutoritzacioHores::aplica($workLog->fresh());
            // Un fitxatge que ho té tot bé (horari, zona, sense extres ni incidències) s'aprova sol.
            \App\Services\AprovacioAutomatica::intenta($workLog);
        } elseif (array_key_exists('end_time', $data) && $data['end_time'] !== null && $workLog->segmented) {
            // Jornada segmentada per HITOS (domi): tancar la cua — visita provisional
            // oberta i desplaçament final fins al tancament — i recalcular efectiu.
            $this->workLogs->closeMilestoneTail($workLog);
        }

        return response()->json($workLog->fresh()->load('segments'));
    }

    /**
     * GET /api/v1/work-logs/{workLog}/detail
     * Devuelve el fichaje con sus tramos, modificaciones y alertas.
     */
    public function detail(Request $request, WorkLog $workLog)
    {
        // Accés al registre: titular o staff. (La visibilitat de COORDENADES dins
        // del detall té a més les regles EIPD §6.3 de més avall.)
        $this->ensureOwnerOrStaff($request, $workLog->user_id);
        $workLog->load([
            'user:id,name,work_type,job_profile',
            'segments' => fn($q) => $q->orderBy('segment_number'),
            'justificacioExtra',
            'modifications.user:id,name,role',
            'alerts' => fn($q) => $q->whereNull('dismissed_at'),
        ]);

        // RESTRICCIÓ DE VISUALITZACIÓ (EIPD §6.3): les coordenades es mostren a
        //  (a) el rol ADMIN — control empresarial legítim (art. 20.3 ET); no és accés
        //      "lliure": CADA consulta queda registrada al log d'auditoria,
        //  (b) el PROPI treballador (transparència simètrica, art. 15 RGPD),
        //  (c) altres rols autoritzats NOMÉS si el fichatge està EN CONFLICTE (fora de
        //      zona/radi, rebutjat, fora de quadrant o amb alerta pendent), o
        //  (d) amb MOTIU d'auditoria explícit (?motiu=...), que queda registrat.
        // La resta de consultes reben el registre SENSE coordenades (booleans i
        // distàncies sí: el control funciona sense exposar la posició).
        $esAdmin = $request->user() && $request->user()->role === 'admin';
        $esPropi = $request->user() && $request->user()->id === $workLog->user_id;
        $conflicte = $workLog->out_of_schedule
            || $workLog->location_match === false
            || $workLog->alerts->isNotEmpty()
            || $workLog->segments->contains(fn ($s) => ! $s->in_zone
                || $s->home_verification === 'fora_radi' || $s->status === 'rejected');
        $motiu = trim((string) $request->query('motiu', ''));

        if ($esAdmin || $esPropi || $conflicte || $motiu !== '') {
            $desc = "Consulta del detall del fichatge #{$workLog->id} AMB coordenades — "
                . ($esAdmin ? 'rol admin (control art. 20.3 ET)'
                : ($esPropi ? 'titular de les dades'
                : ($conflicte ? 'cas en conflicte (revisió)' : "auditoria justificada: {$motiu}")));
            $this->logLocationAccess($request, $desc);
        } else {
            $this->logLocationAccess($request, "Consulta del detall del fichatge #{$workLog->id} sense coordenades (fora de conflicte i sense motiu)");
            $workLog->makeHidden(['start_location_lat', 'start_location_lng', 'end_location_lat', 'end_location_lng']);
            $workLog->segments->each(fn ($s) => $s->makeHidden(['start_lat', 'start_lng', 'end_lat', 'end_lng']));
            $workLog->setAttribute('coords_restringides', true);
        }

        // server_time: perque el frontend pugui corregir comptadors (p.ex. la pausa
        // obligatoria) si el rellotge del dispositiu del treballador va desquadrat,
        // sense dependre que el seu rellotge local sigui fiable. Convertit a UTC real
        // explicitament (mateix conveni que start_time): aixi Carbon el serialitza amb
        // una 'Z' veritable i el frontend el pot comparar be amb el seu Date.now().
        return response()->json(array_merge($workLog->toArray(), [
            'server_time' => now()->copy()->utc()->toISOString(),
            // Moviment del saldo de minuts d'aquest dia (null si el saldo no està actiu o no n'hi ha cap).
            'saldo_minuts' => \App\Services\SaldoMinuts::apuntDe($workLog->id),
        ]));
    }

    /**
     * POST /api/v1/work-logs/{workLog}/start-break
     * Inicia la pausa obligatoria.
     */
    public function startBreak(Request $request, WorkLog $workLog)
    {
        $this->ensureOwnerOrStaff($request, $workLog->user_id);
        $geo = $request->validate(['location_match' => 'nullable|boolean']);
        $now = $this->workLogs->getAccurateTime();
        $settings = \App\Models\BreakSetting::getSettings();
        // Hora de Madrid directa (mateix conveni que start_time/end_time).
        $nowLocal = $now->toDateTimeString();

        // Dues peticions alhora (el temporitzador i la comprovació periòdica del front) passaven
        // totes dues la comprovació i quedaven dues «pausa iniciada». Comprovar i escriure van dins
        // de la mateixa transacció amb la fila bloquejada: la segona espera i ja veu la pausa en curs.
        $rebuig = \Illuminate\Support\Facades\DB::transaction(function () use ($workLog, $request, $geo, $now, $nowLocal, $settings) {
            $log = WorkLog::whereKey($workLog->id)->lockForUpdate()->first();
            if ($log->break_status === 'active') {
                return ['message' => 'La pausa ja està en curs'];
            }
            // Una pausa ja feta no es torna a obrir: sobreescriuria break_start_time de la primera
            // i el registre quedaria amb un inici nou i el final de l'antiga.
            if (in_array($log->break_status, ['completed', 'skipped'], true) || $log->break_end_time) {
                return ['message' => 'La pausa d\'aquesta jornada ja s\'ha fet', 'ja_feta' => true];
            }

            $log->update([
                'break_start_time' => $nowLocal,
                'break_start_location_match' => $geo['location_match'] ?? null,
                'break_status' => 'active',
                'break_required' => true,
            ]);

            \App\Models\WorkLogModification::create([
                'work_log_id' => $log->id,
                'user_id' => $request->user()->id,
                'action' => 'break_started',
                'new_values' => ['break_start_time' => $now->toDateTimeString()],
                'comment' => 'Pausa obligatòria iniciada (' . $settings->break_duration_minutes . ' minuts)',
            ]);

            return null;
        });
        if ($rebuig) {
            return response()->json($rebuig, 409);
        }

        return response()->json([
            'work_log' => $workLog->fresh(),
            'break_duration_minutes' => $settings->break_duration_minutes,
            'break_start_time' => $nowLocal,
            // server_time SÍ va en UTC real (amb 'Z' veritable): només serveix perquè el
            // frontend calculi un offset relatiu contra Date.now(), no es guarda a BD.
            'server_time' => $now->copy()->utc()->toISOString(),
        ]);
    }

    /**
     * POST /api/v1/work-logs/{workLog}/complete-break
     * Completa la pausa obligatoria.
     */
    public function completeBreak(Request $request, WorkLog $workLog)
    {
        $this->ensureOwnerOrStaff($request, $workLog->user_id);
        $now = $this->workLogs->getAccurateTime();

        $geo = $request->validate(['location_match' => 'nullable|boolean']);
        $durada = (int) \App\Models\BreakSetting::getSettings()->break_duration_minutes;
        $pausa = app(\App\Services\PausaObligatoria::class);

        \Illuminate\Support\Facades\DB::transaction(function () use ($workLog, $request, $geo, $now, $durada, $pausa) {
            $log = WorkLog::whereKey($workLog->id)->lockForUpdate()->first();
            // Ja la va tancar el servidor (worklogs:pausa-automatica): no es reescriu.
            if ($log->break_status === 'completed' && $log->break_end_time) {
                return;
            }
            // Si la pantalla es reobre més tard, la pausa no s'allarga: com a molt inici + durada.
            $fi = $pausa->horaFi($log, $now, $durada)->toDateTimeString();
            $log->update([
                'break_end_time' => $fi,
                'break_end_location_match' => $geo['location_match'] ?? null,
                'break_status' => 'completed',
            ]);

            \App\Models\WorkLogModification::create([
                'work_log_id' => $log->id,
                'user_id' => $request->user()->id,
                'action' => 'break_completed',
                'new_values' => ['break_end_time' => $fi],
                'comment' => 'Pausa obligatòria completada',
            ]);
        });

        return response()->json($workLog->fresh());
    }

    /**
     * POST /api/v1/work-logs/{workLog}/skip-break
     * Omite la pausa obligatoria (con justificación).
     */
    public function skipBreak(Request $request, WorkLog $workLog)
    {
        $this->ensureOwnerOrStaff($request, $workLog->user_id);
        $request->validate(['reason' => 'nullable|string']);

        $workLog->update([
            'break_status' => 'skipped',
        ]);

        \App\Models\WorkLogModification::create([
            'work_log_id' => $workLog->id,
            'user_id' => $request->user()->id,
            'action' => 'break_skipped',
            'new_values' => ['reason' => $request->reason],
            'comment' => 'Pausa obligatòria omesa: ' . ($request->reason ?? 'Sense motiu'),
        ]);

        return response()->json($workLog->fresh());
    }
}
