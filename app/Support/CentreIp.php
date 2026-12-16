<?php

namespace App\Support;

/** Tradueix una adreça IP al centre de treball (config/centres.php). */
class CentreIp
{
    /** @return string|null  nom del centre, «Fora dels centres», o null si no hi ha IP */
    public static function de(?string $ip): ?string
    {
        $ip = trim((string) $ip);
        if ($ip === '') return null;
        foreach (config('centres.ips', []) as $centre => $prefixos) {
            foreach ((array) $prefixos as $p) {
                if ($p !== '' && str_starts_with($ip, $p)) return $centre;
            }
        }
        // Una IP privada que no és de cap centre conegut no és «fora»: potser és un centre per afegir.
        if (preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|127\.)/', $ip)) return 'Xarxa interna (centre sense registrar)';

        return config('centres.fora', 'Fora dels centres');
    }

    public static function noms(): array
    {
        return array_merge(array_keys(config('centres.ips', [])), [config('centres.fora', 'Fora dels centres')]);
    }

    /** Aplica a una consulta d'audit_logs el filtre per centre (un nom de config/centres.php o «Fora dels centres»). */
    public static function filtra($query, string $centre)
    {
        $prefixos = config('centres.ips', []);
        $esc = fn (string $p) => str_replace(['%', '_'], ['\\%', '\\_'], $p) . '%';
        if (isset($prefixos[$centre])) {
            return $query->where(function ($w) use ($prefixos, $centre, $esc) {
                foreach ((array) $prefixos[$centre] as $p) $w->orWhere('ip_address', 'like', $esc($p));
            });
        }
        if ($centre === config('centres.fora', 'Fora dels centres')) {
            // «Fora»: ni d'un centre conegut ni d'una xarxa interna
            return $query->whereNotNull('ip_address')->where(function ($w) use ($prefixos, $esc) {
                foreach ($prefixos as $ps) foreach ((array) $ps as $p) $w->where('ip_address', 'not like', $esc($p));
                foreach (['10.', '192.168.', '127.'] as $p) $w->where('ip_address', 'not like', $p . '%');
            });
        }

        return $query;
    }

    /** Tots els prefixos d'IP dels centres coneguts. */
    public static function prefixos(): array
    {
        $tots = [];
        foreach (config('centres.ips', []) as $ps) foreach ((array) $ps as $p) if ($p !== '') $tots[] = $p;

        return $tots;
    }

    /** Aquesta IP és d'un centre conegut? (no compta «Fora» ni xarxa interna sense registrar) */
    public static function dins(?string $ip): bool
    {
        $ip = trim((string) $ip);
        foreach (self::prefixos() as $p) if ($ip !== '' && str_starts_with($ip, $p)) return true;

        return false;
    }

    /** Fragment SQL «la IP és d'un centre» + els seus paràmetres (per a SUM(CASE …)). */
    public static function sqlDins(): array
    {
        $ps = self::prefixos();
        if (! $ps) return ['0 = 1', []];

        return ['(' . implode(' OR ', array_fill(0, count($ps), 'audit_logs.ip_address LIKE ?')) . ')', array_map(fn ($p) => $p . '%', $ps)];
    }

    /** Filtra audit_logs a les files amb IP d'un centre conegut. */
    public static function enCentres($query)
    {
        [$sql, $b] = self::sqlDins();

        return $query->whereRaw($sql, $b);
    }

    /** Filtra audit_logs a les files que NO són d'un centre conegut (inclou les sense IP). */
    public static function foraDeCentres($query)
    {
        [$sql, $b] = self::sqlDins();

        return $query->whereRaw("NOT ($sql) OR audit_logs.ip_address IS NULL", $b);
    }
}
