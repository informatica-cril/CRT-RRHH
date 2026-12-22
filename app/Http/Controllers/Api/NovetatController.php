<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Novetat;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NovetatController extends Controller
{
    /** Novetats vigents que corresponen a qui pregunta. */
    public function index(Request $request)
    {
        $meu = $request->user()->role === 'worker' ? 'treballador' : 'gestio';

        return Novetat::whereNull('retirada_at')
            ->whereIn('per', ['tothom', $meu])
            ->orderByDesc('id')
            ->limit(30)
            ->get(['id', 'per', 'text', 'created_at']);
    }

    /** Totes, també les retirades, per a la pantalla de publicació. */
    public function gestio()
    {
        return Novetat::with('autor:id,name')->orderByDesc('id')->limit(200)->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'text' => 'required|string|max:2000',
            'per' => ['required', Rule::in(Novetat::PER)],
        ]);

        $novetat = Novetat::create($data + ['autor_id' => $request->user()->id]);
        $this->anota($request, 'novetat_publicada', $novetat, 'Novetat publicada (' . $novetat->per . ')');

        return response()->json($novetat, 201);
    }

    public function retira(Request $request, Novetat $novetat)
    {
        if (! $novetat->retirada_at) {
            $novetat->update(['retirada_at' => now()]);
            $this->anota($request, 'novetat_retirada', $novetat, 'Novetat retirada');
        }

        return $novetat;
    }

    private function anota(Request $request, string $accio, Novetat $novetat, string $descripcio): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $accio,
            'entity_type' => 'novetat',
            'entity_id' => $novetat->id,
            'description' => $descripcio,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);
    }
}
