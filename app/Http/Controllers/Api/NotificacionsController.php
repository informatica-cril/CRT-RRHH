<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Incidencia;
use App\Models\WorkLog;
use App\Models\WorkLogAlert;
use App\Services\HorariDia;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * GET /api/v1/notificacions — tot el que l'app ha d'avisar a la persona, en una sola crida:
 *  - les seves alertes pendents (fitxatge, pausa, audiència, tram rebutjat…),
 *  - les respostes que li han donat a les seves incidències i encara no ha vist,
 *  - si gestiona incidències (RRHH, Informàtica, Superior): les que són noves al seu àmbit.
 * Les notificacions no es guarden: són l'estat actual. Desapareixen soles quan la causa es resol
 * (alerta descartada, resposta vista, incidència atesa), així el comptador baixa de veres.
 */
class NotificacionsController extends Controller
{
    private const URGENTS = ['no_clock_out', 'break_required', 'audiencia', 'segment_rejected'];

    private const TITOLS = [
        'no_clock_in' => "No has fitxat l'entrada", 'no_clock_out' => 'Tens un fitxatge sense tancar',
        'break_required' => 'Cal fer la pausa obligatòria', 'audiencia' => 'Marcatge pendent de revisió',
        'segment_rejected' => 'Una part del fitxatge s\'ha rebutjat', 'out_of_zone' => 'Fitxatge fora de zona',
        'resolucio_rrhh' => 'Sol·licitud resolta',
    ];

    public function index(Request $request)
    {
        $u = $request->user();
        $items = [];

        $alertes = WorkLogAlert::where('user_id', $u->id)->pending()
            ->where(fn ($q) => $q->whereNull('sent_at')->orWhere('sent_at', '<=', now()))
            ->orderBy('scheduled_at')->limit(50)->get();
        foreach ($alertes as $a) {
            $detall = in_array($a->type, ['audiencia', 'segment_rejected'], true) && $a->work_log_id;
            $items[] = [
                'id' => "alerta-{$a->id}", 'tipus' => 'alerta', 'nivell' => in_array($a->type, self::URGENTS, true) ? 'urgent' : 'info',
                'titol' => self::TITOLS[$a->type] ?? 'Tens un avís pendent', 'text' => (string) $a->message,
                'enllac' => $detall ? "/work-logs/{$a->work_log_id}/detail" : null,
                'accio' => $detall ? 'Obrir i respondre' : null, 'alerta_id' => $a->id,
            ];
        }

        // Jornada d'avui sense tancar quan l'horari ja ha acabat (abans era un correu). Surt mentre continuï oberta.
        $ara = now('Europe/Madrid');
        $oberta = WorkLog::where('user_id', $u->id)->whereNull('end_time')->whereDate('date', $ara->toDateString())->latest('id')->first();
        if ($oberta) {
            $trams = HorariDia::trams($u, $ara->toDateString());
            $final = $trams ? (end($trams)['end'] ?? null) : null;
            if ($final && $ara->gte(Carbon::parse($ara->toDateString() . ' ' . $final, 'Europe/Madrid'))) {
                $items[] = [
                    'id' => "jornada-oberta-{$oberta->id}", 'tipus' => 'alerta', 'nivell' => 'urgent',
                    'titol' => 'Tens un fitxatge sense tancar',
                    'text' => "La teva jornada d'avui havia d'acabar a les " . substr($final, 0, 5) . ' i encara no has fitxat la sortida.',
                    'enllac' => '/worker', 'accio' => 'Anar a fitxar',
                ];
            }
        }

        $meves = Incidencia::with('missatges')->where('user_id', $u->id)->latest()->limit(100)->get();
        foreach ($meves as $i) {
            $vist = $i->vist_treballador_at;
            $ultim = $i->missatges->where('user_id', '!=', $i->user_id)->sortBy('id')->last();
            $quan = $ultim?->created_at;
            if ($i->resolta_at && (! $quan || $i->resolta_at->gt($quan))) $quan = $i->resolta_at;
            if ($quan && (! $vist || $quan->gt($vist))) {
                $items[] = [
                    'id' => "resposta-{$i->id}-" . $quan->timestamp, 'tipus' => 'incidencia', 'nivell' => 'info',
                    'titol' => 'Resposta a la teva incidència', 'text' => $i->assumpte,
                    'enllac' => '/worker/incidencia', 'accio' => 'Veure la resposta',
                ];
            }
        }

        // Resposta a una proposta de canvi de zona o horari que encara no ha vist.
        foreach (\App\Models\CanviSollicitud::where('user_id', $u->id)->whereIn('estat', ['acceptada', 'rebutjada'])
            ->whereNull('vist_treballador_at')->latest('resolta_at')->limit(5)->get() as $c) {
            $quin = $c->tipus === 'zona' ? 'zona' : 'horari';
            $items[] = [
                'id' => "canvi-{$c->id}", 'tipus' => 'incidencia', 'nivell' => 'info',
                'titol' => $c->estat === 'acceptada' ? "Canvi de {$quin} acceptat" : "Canvi de {$quin} rebutjat",
                'text' => $c->estat === 'acceptada' ? "RRHH ha acceptat la teva proposta i ja està aplicada." : "RRHH no l'ha acceptat: tot continua igual.",
                'enllac' => '/worker/canvis', 'accio' => 'Veure-ho',
            ];
        }

        $destinataris = IncidenciaController::destinatarisDe($u);
        if ($destinataris) {
            $noves = Incidencia::peraAtendre($destinataris);
            $n = $noves->count();
            if ($n > 0) {
                $items[] = [
                    'id' => 'incidencies-noves-' . $noves->max('id') . '-' . $noves->sum(fn ($i) => $i->missatges->count()), 'tipus' => 'incidencia', 'nivell' => 'urgent',
                    'titol' => $n === 1 ? 'Tens una incidència per atendre' : "Tens {$n} incidències per atendre",
                    'text' => 'Algú espera la teva resposta.', 'enllac' => '/incidencies', 'accio' => 'Obrir les incidències',
                ];
            }
        }

        // Marques sense ubicació d'avui i ahir: RRHH ho sap al moment i decideix si ho dona per bo.
        if (in_array($u->role, ['admin', 'hr'], true)) {
            $sense = \App\Models\WorkLogModification::with('workLog.user:id,name')->where('action', 'registre_manual')
                ->where('created_at', '>=', $ara->copy()->subDay()->startOfDay())->orderByDesc('id')->get();
            if ($sense->isNotEmpty()) {
                $qui = $sense->map(fn ($m) => $m->workLog?->user?->name)->filter()->unique()->values();
                $mes = $qui->count() - 3;
                $items[] = [
                    'id' => 'sense-ubicacio-' . $sense->first()->id, 'tipus' => 'sense_ubicacio', 'nivell' => 'urgent',
                    'titol' => $sense->count() === 1 ? 'Un fitxatge sense ubicació' : $sense->count() . ' fitxatges sense ubicació',
                    'text' => $qui->take(3)->implode(', ') . ($mes > 0 ? " i {$mes} més" : '') . '. Avui o ahir.',
                    'enllac' => '/sense-ubicacio', 'accio' => 'Veure qui',
                ];
            }
        }

        // Treballadors que tenen DENEGAT el permís d'ubicació (segons el seu darrer accés o fitxatge d'avui/ahir).
        if (in_array($u->role, ['admin', 'hr'], true)) {
            $ultims = \App\Models\AuditLog::whereNotNull('permis_ubicacio')->whereNotNull('user_id')
                ->where('created_at', '>=', $ara->copy()->subDay()->startOfDay())
                ->whereHas('user', fn ($q) => $q->where('role', 'worker'))
                ->orderBy('id')->get(['id', 'user_id', 'permis_ubicacio'])->keyBy('user_id'); // el darrer de cada persona guanya
            $denegats = $ultims->filter(fn ($l) => $l->permis_ubicacio === 'denied');
            if ($denegats->isNotEmpty()) {
                $qui = \App\Models\User::whereIn('id', $denegats->keys())->orderBy('name')->pluck('name');
                $mes = $qui->count() - 3;
                $items[] = [
                    'id' => 'permis-ubicacio-' . $denegats->max('id'), 'tipus' => 'ubicacio', 'nivell' => 'urgent',
                    'titol' => $qui->count() === 1 ? 'Una persona té el permís d\'ubicació denegat' : "{$qui->count()} persones tenen el permís d'ubicació denegat",
                    'text' => $qui->take(3)->implode(', ') . ($mes > 0 ? " i {$mes} més" : '') . '. Han de reactivar-lo per fitxar amb ubicació.',
                    'enllac' => '/origen-fitxatges?permis=denied', 'accio' => 'Veure-ho',
                ];
            }
        }

        // Retards de més de 15 minuts per revisar (últims 7 dies). Surt des que la persona fitxa l'entrada i
        // desapareix quan RRHH aprova o rebutja el fitxatge. Un retard nou torna a avisar (l'id canvia).
        if (in_array($u->role, ['admin', 'hr'], true)) {
            $desDe = $ara->copy()->subDays(6)->toDateString();
            $candidats = WorkLog::where('status', 'pending')->whereDate('date', '>=', $desDe)->pluck('id');
            $retards = \App\Services\Retards::de($candidats);
            if ($retards) {
                $files = WorkLog::with('user:id,name')->whereIn('id', array_keys($retards))->orderByDesc('start_time')->get();
                $noms = $files->take(3)->map(fn ($l) => "{$l->user?->name} ({$retards[$l->id]} min, "
                    . Carbon::parse($l->getRawOriginal('date'))->format('d/m') . ')')->implode(', ');
                $mes = $files->count() - 3;
                $items[] = [
                    'id' => 'retards-' . max(array_keys($retards)), 'tipus' => 'retard', 'nivell' => 'urgent',
                    'titol' => $files->count() === 1 ? 'Una entrada amb més de 15 min de retard' : $files->count() . ' entrades amb més de 15 min de retard',
                    'text' => $noms . ($mes > 0 ? " i {$mes} més" : '') . '.',
                    'enllac' => '/work-logs?vista=tots', 'accio' => 'Revisar fitxatges',   // «Tots»: hi surten les jornades encara obertes
                ];
            }
        }

        // L'id és fix: si canvia qui hi és no és un avís nou (abans tornava a sortir després de la ✕).
        // Saldo de minuts: persones al tope. RRHH i Superior han de decidir què se'n fa; desapareix quan ho decideixen.
        if (in_array($u->role, ['admin', 'hr'], true)) {
            $tope = \App\Services\SaldoMinuts::alTope();
            if ($tope) {
                $noms = collect($tope)->take(3)->pluck('nom')->implode(', ');
                $mes = count($tope) - 3;
                $items[] = [
                    'id' => 'saldo-tope', 'tipus' => 'saldo', 'nivell' => 'urgent',
                    'titol' => count($tope) === 1 ? '1 persona ha arribat al límit del saldo de minuts' : count($tope) . ' persones han arribat al límit del saldo de minuts',
                    'text' => $noms . ($mes > 0 ? " i {$mes} més" : '') . '. Cal decidir què se\'n fa: compensar-lo, ajustar-lo o posar-lo a zero.',
                    'enllac' => '/work-logs?saldos=tope', 'accio' => 'Veure i decidir',
                ];
            }
        }

        return response()->json(['items' => $items, 'total' => count($items)]);
    }
}
