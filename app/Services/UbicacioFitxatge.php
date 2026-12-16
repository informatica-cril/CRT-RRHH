<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Http\Request;

/** Deixa a l'auditoria cada fitxatge amb la indicació de si portava ubicació (GPS) o no. Mai bloqueja. */
class UbicacioFitxatge
{
    public static function anota(Request $request, int $userId, string $moment, bool $ambUbicacio, ?string $gpsError = null, bool $manual = false, ?int $workLogId = null): void
    {
        try {
            $nom = $moment === 'SORTIDA' ? 'Sortida' : 'Entrada';
            $motiu = '';
            if (! $ambUbicacio) {
                $parts = [];
                if ($gpsError === 'denied') $parts[] = 'ubicació denegada al dispositiu';
                elseif ($gpsError) $parts[] = 'no s\'ha pogut obtenir la ubicació';
                if ($manual) $parts[] = 'registre manual amb justificació';
                $motiu = $parts ? ' (' . implode(' · ', $parts) . ')' : '';
            }
            $perGestio = (int) $request->user()?->id !== $userId ? ' · fet per gestió' : '';
            AuditLog::create([
                'user_id' => $userId, 'action' => 'FITXATGE_' . $moment, 'entity_type' => 'work_log', 'entity_id' => $workLogId,
                'description' => $nom . ($ambUbicacio ? ' amb ubicació' : ' sense ubicació' . $motiu) . $perGestio,
                'ubicacio' => $ambUbicacio,
                'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 500),
            ]);
        } catch (\Throwable $e) {
            // la traça no pot bloquejar el fitxatge
        }
    }
}
