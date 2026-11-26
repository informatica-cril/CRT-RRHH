<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkLog;
use App\Services\ConteigJornada;
use Carbon\Carbon;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Previst / real / computable (només RRHH i admin, a les rutes). Només llegeix.
 * GET /api/v1/conteig-jornada?des=&fins=[&user_id=][&per=dia|setmana|mes]  i  /conteig-jornada/export
 */
class ConteigJornadaController extends Controller
{
    private const MAX_DIES = 93;
    private const MOTIUS = ['atencio_pacient' => 'Atenció a un pacient', 'desplacament' => 'Desplaçament',
        'recuperacio' => "Recuperació d'hores", 'oblit' => 'Oblit en fitxar', 'altre' => 'Un altre motiu'];

    public function index(Request $request)
    {
        [$files, $d] = $this->calcula($request);

        return response()->json(['des' => $d['des'], 'fins' => $d['fins'], 'per' => $d['per'], 'files' => $files]);
    }

    public function export(Request $request)
    {
        [$files, $d] = $this->calcula($request);
        $ss = new Spreadsheet();
        $sh = $ss->getActiveSheet();
        $sh->setTitle('Conteig');
        $sh->setCellValue('A1', "Hores previstes, reals i que compten · del {$d['des']} al {$d['fins']}");
        $sh->setCellValue('A2', 'Hores en format decimal. El registre de jornada no es modifica. Dies passats sense quadrant: plantilla setmanal actual.');
        $sh->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $cap = ['Treballador/a', 'Període', 'Previst', 'Real', 'Compten', 'Real - previst', 'Pendent', 'Denegat', 'Rebutjat', 'Observacions', 'Justificacions'];
        $sh->fromArray($cap, null, 'A4');
        $sh->getStyle('A4:K4')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sh->getStyle('A4:K4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1A3A5C');

        $fila = 5;
        foreach ($files as $f) {
            $just = collect($f['justificacions'])->map(fn ($j) => $j['dia'] . ' · ' . $j['minuts'] . ' min · '
                . (! $j['automatica'] ? (self::MOTIUS[$j['motiu']] ?? $j['motiu']) . ': ' . $j['explicacio']
                    . ($j['horari_no_coincideix'] ? " [diu que acabava a les {$j['hora_fi_declarada']}]" : '')
                    . ($j['hora_fi_real'] ? " [diu que va deixar de treballar a les {$j['hora_fi_real']}]" : '')
                    : 'Excés de jornada (missatge automàtic, sense explicació)'))->implode(' | ');
            $valors = array_map(fn ($c) => round($f[$c] / 60, 2), ['previst', 'real', 'computable', 'diferencia', 'pendent', 'denegat', 'rebutjat']);
            $sh->fromArray($valors, null, "C{$fila}", true);
            // El text escrit per les persones va com a text: res que comenci per «=» s'executa com a fórmula.
            foreach (['A' => $f['persona'], 'B' => $f['periode'], 'J' => implode(', ', $f['notes']), 'K' => $just] as $col => $text) {
                $sh->setCellValueExplicit("{$col}{$fila}", (string) $text, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $fila++;
        }
        $ultima = max(5, $fila - 1);
        $sh->setCellValue("A{$fila}", 'TOTAL');
        foreach (range('C', 'I') as $c) $sh->setCellValue("{$c}{$fila}", "=SUBTOTAL(9,{$c}5:{$c}{$ultima})");
        $sh->getStyle("A{$fila}:K{$fila}")->getFont()->setBold(true);
        $sh->getStyle("C5:I{$fila}")->getNumberFormat()->setFormatCode('0.00');
        $sh->setAutoFilter("A4:K{$ultima}");
        $sh->freezePane('C5');
        foreach (range('A', 'J') as $c) $sh->getColumnDimension($c)->setAutoSize(true);
        $sh->getColumnDimension('K')->setWidth(80);

        try {
            AuditLog::create([
                'user_id' => $request->user()->id, 'action' => 'EXPORT_CONTEIG', 'entity_type' => 'work_log',
                'description' => "Exportació del conteig de jornada del {$d['des']} al {$d['fins']} ({$files->count()} files)",
                'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->streamDownload(fn () => (new Xlsx($ss))->save('php://output'), "conteig_{$d['des']}_{$d['fins']}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    private function calcula(Request $request): array
    {
        $d = $request->validate([
            'des' => 'required|date_format:Y-m-d',
            'fins' => 'required|date_format:Y-m-d|after_or_equal:des',
            'user_id' => 'nullable|integer|exists:users,id',
            'per' => 'nullable|in:dia,setmana,mes',
        ]);
        $d['per'] ??= 'mes';
        $des = Carbon::parse($d['des']);
        $fins = Carbon::parse($d['fins']);
        abort_if($des->diffInDays($fins) >= self::MAX_DIES, 422, 'Tria com a màxim ' . self::MAX_DIES . ' dies.');

        $persones = ($d['user_id'] ?? null)
            ? User::with('workSchedule')->whereKey($d['user_id'])->get()
            // Qui té jornada: plantilla actual amb horari de treballador, i qualsevol amb fitxatges al període.
            : User::with('workSchedule')->where(fn ($q) => $q->where(fn ($a) => $a->where('role', 'worker')->where('active', true))
                ->orWhereIn('id', WorkLog::whereDate('date', '>=', $d['des'])->whereDate('date', '<=', $d['fins'])->select('user_id')))->orderBy('name')->get();

        return [ConteigJornada::agrupa(ConteigJornada::dies($persones, $des, $fins), $d['per']), $d];
    }
}
