<?php

namespace App\Support;

/**
 * Interpreta el «user agent» que ja es desa a l'auditoria i en treu marca, model, navegador i
 * tipus de dispositiu. No guarda res de nou: només llegeix el text que ja hi ha, així serveix
 * també per als registres antics.
 *
 * Limitació coneguda: Chrome i el WebView d'Android redueixen el user agent i, en molts mòbils,
 * ja no hi diuen el model (apareix un «K»). Aleshores es mostra la marca/sistema però no el model.
 */
class DispositiuInfo
{
    /** Prefix del codi de model → marca (Android). Ordre: de més específic a més general. */
    private const MARQUES = [
        '/^(SM-|GT-|SC-|SCH-|SGH-|SHV-|Galaxy)/i' => 'Samsung',
        '/^Pixel/i' => 'Google',
        '/^(Redmi|POCO|Mi\s|MI\s|M\d{4}[A-Z]\d|2\d{6,}[A-Z]?$|Xiaomi)/i' => 'Xiaomi',
        '/^(moto|XT\d{3,})/i' => 'Motorola',
        '/^(HUAWEI|[A-Z]{3}-(L|LX|AL|TL)\d)/i' => 'Huawei',
        '/^(HONOR|[A-Z]{3}-NX\d)/i' => 'Honor',
        '/^(ONEPLUS|OnePlus|[A-Z]{2}\d{4}$)/' => 'OnePlus',
        '/^(CPH|OPPO)/i' => 'OPPO',
        '/^(RMX|realme)/i' => 'Realme',
        '/^(vivo|V\d{4}[A-Z]?$)/i' => 'Vivo',
        '/^(Lenovo|TB[-\s]|TB\d{3})/i' => 'Lenovo',
        '/^(Nokia|TA-\d)/i' => 'Nokia',
        '/^(Sony|SO-|XQ-|C\d{4}$)/i' => 'Sony',
        '/^(LG|LM-|LG-)/i' => 'LG',
        '/^(Alcatel|ALCATEL|TCL)/i' => 'Alcatel/TCL',
        '/^(KFT|KFM|KFS|KFA|Kindle|Fire)/i' => 'Amazon',
        '/^(ZTE|Blade)/i' => 'ZTE',
        '/^(Asus|ASUS|ZenFone|K0\d{2})/i' => 'Asus',
    ];

    /** Marca d'un codi de model Android («SM-T510» → Samsung), o null si no el coneixem. */
    public static function marcaDe(string $model): ?string
    {
        foreach (self::MARQUES as $patro => $nom) {
            if (preg_match($patro, $model)) return $nom;
        }

        return null;
    }

    /** @return array{marca:?string,model:?string,navegador:?string,so:?string,tipus:?string,app:bool,resum:string} */
    public static function analitza(?string $ua): array
    {
        $ua = trim((string) $ua);
        $buit = ['marca' => null, 'model' => null, 'navegador' => null, 'so' => null, 'tipus' => null, 'app' => false, 'resum' => ''];
        if ($ua === '') return $buit;

        $marca = $model = $so = null;
        $mobil = stripos($ua, 'Mobile') !== false;

        if (preg_match('/Android\s+([\d.]+)\s*;\s*([^;)]*)/i', $ua, $m)) {
            $so = 'Android ' . $m[1];
            $cru = trim(preg_replace('/\s+Build\/.*$/i', '', $m[2]));
            // «K» (o «Android») és el que posa Chrome quan amaga el model.
            if ($cru !== '' && ! preg_match('/^(K|Android|Mobile|wv)$/i', $cru) && ! preg_match('/^[a-z]{2}(-[A-Za-z]{2})?$/', $cru)) {
                $model = $cru;
                foreach (self::MARQUES as $patro => $nom) {
                    if (preg_match($patro, $cru)) { $marca = $nom; break; }
                }
                // Si el model ja porta el nom de la marca davant («samsung SM-T510»), el separem.
                if (preg_match('/^(samsung|xiaomi|huawei|honor|motorola|oneplus|oppo|realme|vivo|lenovo|nokia|sony|lg|asus|google|zte)\s+(.+)$/i', $cru, $mm)) {
                    $marca = ucfirst(strtolower($mm[1]));
                    $model = $mm[2];
                }
                if ($marca === 'Samsung' && preg_match('/^SM-/i', (string) $model) === 0) { /* model ja net */ }
            }
            $tipus = $mobil ? 'mòbil' : 'tauleta';
        } elseif (preg_match('/iPad/i', $ua)) {
            [$marca, $model, $tipus] = ['Apple', 'iPad', 'tauleta'];
            $so = preg_match('/OS (\d+)[_.](\d+)/', $ua, $m) ? "iPadOS {$m[1]}.{$m[2]}" : 'iPadOS';
        } elseif (preg_match('/iPhone|iPod/i', $ua)) {
            [$marca, $model, $tipus] = ['Apple', 'iPhone', 'mòbil'];
            $so = preg_match('/OS (\d+)[_.](\d+)/', $ua, $m) ? "iOS {$m[1]}.{$m[2]}" : 'iOS';
        } elseif (preg_match('/Windows NT ([\d.]+)/', $ua, $m)) {
            $so = ['10.0' => 'Windows 10/11', '6.3' => 'Windows 8.1', '6.1' => 'Windows 7'][$m[1]] ?? 'Windows';
            $tipus = 'ordinador';
        } elseif (preg_match('/Macintosh|Mac OS X/i', $ua)) {
            [$marca, $so, $tipus] = ['Apple', 'macOS', 'ordinador'];
        } elseif (preg_match('/CrOS/', $ua)) {
            [$so, $tipus] = ['ChromeOS', 'ordinador'];
        } elseif (preg_match('/Linux|X11/i', $ua)) {
            [$so, $tipus] = ['Linux', 'ordinador'];
        } else {
            $tipus = null;
        }

        // Navegador (l'ordre importa: molts es fan passar per Chrome o Safari).
        $app = (bool) preg_match('/;\s*wv\)|\bwv\b/i', $ua) || stripos($ua, 'Capacitor') !== false;
        $navegador = null;
        $versio = fn(string $re) => preg_match($re, $ua, $v) ? ' ' . explode('.', $v[1])[0] : '';
        if (preg_match('/EdgA?\/|EdgiOS\/|Edge\//', $ua)) $navegador = 'Edge' . $versio('/Edg[A-Za-z]*\/([\d.]+)/');
        elseif (preg_match('/OPR\/|OPiOS\/|Opera/', $ua)) $navegador = 'Opera' . $versio('/(?:OPR|OPiOS|Opera)\/([\d.]+)/');
        elseif (stripos($ua, 'SamsungBrowser') !== false) $navegador = 'Samsung Internet' . $versio('/SamsungBrowser\/([\d.]+)/');
        elseif (preg_match('/Firefox\/|FxiOS\//', $ua)) $navegador = 'Firefox' . $versio('/(?:Firefox|FxiOS)\/([\d.]+)/');
        elseif ($app && stripos($ua, 'Android') !== false) $navegador = 'App (WebView)' . $versio('/Chrome\/([\d.]+)/');
        elseif (preg_match('/CriOS\/|Chrome\//', $ua)) $navegador = 'Chrome' . $versio('/(?:CriOS|Chrome)\/([\d.]+)/');
        elseif (preg_match('/Safari\//', $ua) && preg_match('/Version\//', $ua)) $navegador = 'Safari' . $versio('/Version\/([\d.]+)/');
        elseif ($app) $navegador = 'App (WebView)';
        elseif (stripos($ua, 'okhttp') !== false) { $navegador = 'App nativa'; }
        elseif (preg_match('/^(curl|PostmanRuntime|python|Go-http|Java)/i', $ua)) { $navegador = 'Eina automàtica'; }

        $dispositiu = trim(($marca ?? '') . ' ' . ($model ?? ''));
        if ($dispositiu === '' && $so) $dispositiu = $so;
        $resum = trim($dispositiu . ($navegador ? ' · ' . $navegador : ''), ' ·');

        return ['marca' => $marca, 'model' => $model, 'navegador' => $navegador, 'so' => $so, 'tipus' => $tipus, 'app' => $app, 'resum' => $resum];
    }
}
