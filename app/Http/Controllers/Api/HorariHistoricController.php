<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HorariHistoric;
use Illuminate\Http\Request;

/**
 * GET /api/v1/horari-historic[?user_id=] — els horaris anteriors, perquè la web calculi els dies passats
 * amb el que tocava. Cadascú veu els seus; qui gestiona persones, els de qui demani o els de tothom.
 */
class HorariHistoricController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['user_id' => 'nullable|integer']);
        $u = $request->user();
        $demanat = isset($data['user_id']) ? (int) $data['user_id'] : null;
        if (! $u->isStaff()) {
            abort_if($demanat !== null && $demanat !== (int) $u->id, 403, 'Només pots veure els teus horaris.');
            $demanat = (int) $u->id;
        }

        return response()->json(HorariHistoric::when($demanat !== null, fn ($q) => $q->where('user_id', $demanat))
            ->orderBy('user_id')->orderBy('fins')->orderBy('id')->get()
            ->map(fn ($f) => ['user_id' => (int) $f->user_id, 'fins' => $f->finsDia(), 'nom' => $f->nom,
                'days' => $f->days, 'rotacio' => $f->rotacio]));
    }
}
