<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TempsExtraJustificacio;
use App\Models\WorkLog;
use App\Models\WorkLogSegment;
use Illuminate\Http\Request;

/** La persona justifica el temps fet fora d'horari i veu el que li han denegat. Només el propi. */
class TempsExtraController extends Controller
{
    public const MOTIUS = ['atencio_pacient', 'desplacament', 'recuperacio', 'oblit', 'altre'];

    /** GET /api/v1/temps-extra/pendents — les justificacions que encara no ha enviat, la més antiga primer. */
    public function pendents(Request $request)
    {
        return response()->json(TempsExtraJustificacio::with('workLog:id,date,start_time,end_time,status')
            ->where('user_id', $request->user()->id)->whereNull('enviada_at')
            ->where('sense_horari', false)->where('minuts', '>', \App\Services\TempsExtra::MARGE_JUSTIFICACIO)
            ->where(fn ($q) => $q->where('minuts_despres', '>', \App\Services\TempsExtra::MARGE_JUSTIFICACIO)
                ->orWhere('created_at', '>=', \App\Services\TempsExtra::TOTAL_DES_DE))
            ->where('created_at', '>=', now()->subDays(60))
            ->whereHas('workLog', fn ($q) => $q->whereNotNull('end_time')->where('status', '!=', 'rejected'))
            ->orderBy('id')->get());
    }

    /** POST /api/v1/temps-extra/{justificacio} — s'envia un sol cop i no canvia cap hora. */
    public function envia(Request $request, TempsExtraJustificacio $justificacio)
    {
        abort_if($justificacio->user_id !== $request->user()->id, 403, 'Només pots justificar els teus fitxatges.');
        $data = $request->validate([
            'hora_fi_declarada' => [$justificacio->sense_horari ? 'nullable' : 'required', 'date_format:H:i'],
            'motiu' => 'required|in:' . implode(',', self::MOTIUS),
            'explicacio' => 'required|string|min:15|max:1000',
            'hora_fi_real' => 'nullable|required_if:motiu,oblit|date_format:H:i',
        ], [
            'hora_fi_declarada.required' => "Indica a quina hora havia d'acabar la teva jornada.",
            'explicacio.required' => 'Explica el motiu.',
            'explicacio.min' => 'Explica-ho una mica més (mínim 15 lletres).',
            'hora_fi_real.required_if' => 'Indica a quina hora vas deixar de treballar.',
        ]);
        $data['explicacio'] = trim($data['explicacio']);
        abort_if(mb_strlen($data['explicacio']) < 15, 422, 'Explica-ho una mica més (mínim 15 lletres).');
        if ($data['motiu'] !== 'oblit') $data['hora_fi_real'] = null;

        // Condicionat a «encara no enviada»: dos enviaments alhora no es trepitgen.
        $n = TempsExtraJustificacio::whereKey($justificacio->id)->whereNull('enviada_at')
            ->update($data + ['enviada_at' => now(), 'automatica' => false]);
        abort_if($n === 0, 409, 'Aquesta justificació ja s\'havia enviat.');

        return response()->json($justificacio->fresh());
    }

    /** POST /api/v1/temps-extra/{justificacio}/tanca — tanca sense explicar-ho: queda el missatge automàtic. */
    public function tanca(Request $request, TempsExtraJustificacio $justificacio)
    {
        abort_if($justificacio->user_id !== $request->user()->id, 403, 'Només pots justificar els teus fitxatges.');
        TempsExtraJustificacio::whereKey($justificacio->id)->whereNull('enviada_at')->update(['enviada_at' => now()]);

        return response()->json($justificacio->fresh());
    }

    /** GET /api/v1/temps-extra/denegats — temps de més denegat dels últims 60 dies, amb el motiu. */
    public function denegats(Request $request)
    {
        $logs = WorkLog::where('user_id', $request->user()->id)
            ->where('date', '>=', now('Europe/Madrid')->subDays(60)->toDateString())
            ->withSum(['segments as minuts_denegats' => fn ($q) => $q->where('no_computa', true)], 'duration_minutes')
            ->orderByDesc('date')->get();

        // Els minuts del marge no els ha denegat ningú: no s'avisen com una denegació (surten a l'historial).
        return response()->json($logs->filter(fn ($l) => (int) $l->minuts_denegats > 0
            && ! str_starts_with((string) $l->motiu_denegacio, 'Dins del marge de '))->values()->map(fn ($l) => [
            'id' => $l->id, 'date' => substr((string) $l->getRawOriginal('date'), 0, 10),
            'minuts' => (int) $l->minuts_denegats, 'motiu' => $l->motiu_denegacio,
        ]));
    }
}
