<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Incidència enviada per un treballador des de l'app (la gestionen RRHH i Superior). */
class Incidencia extends Model
{
    protected $table = 'incidencies';

    public const TIPUS = ['fitxatge', 'horari', 'nomina', 'permisos', 'app', 'altres'];

    /** A qui va dirigida: RRHH (per defecte) o l'equip d'informàtica. */
    public const DESTINATARIS = ['rrhh', 'informatica'];

    /** Estats de gestió (només RRHH i Superior). Els dos últims tanquen la incidència. */
    public const ESTATS_GESTIO = ['nova', 'en_curs', 'esperant', 'resolta', 'descartada'];
    public const ESTATS_TANCATS = ['resolta', 'descartada'];

    /** Urgència, de més a menys. La posa el sistema segons el tipus en crear-la i la gestió la pot canviar. */
    public const URGENCIES = ['urgent', 'normal', 'baixa'];
    public const URGENCIA_PER_TIPUS = ['fitxatge' => 'urgent', 'horari' => 'normal', 'nomina' => 'normal', 'permisos' => 'normal', 'app' => 'normal', 'altres' => 'baixa'];

    /** Dies sense resposta de gestió a partir dels quals la urgència puja un nivell (sense tocar la guardada). */
    public const DIES_ESCALADA = 2;

    protected $fillable = ['user_id', 'tipus', 'destinatari', 'urgencia', 'assumpte', 'descripcio', 'estat', 'estat_gestio', 'resolta_per', 'resolta_at', 'nota_resolucio', 'vist_treballador_at'];

    protected $casts = ['resolta_at' => 'datetime', 'vist_treballador_at' => 'datetime'];

    /**
     * Incidències que esperen una acció de qui les gestiona: obertes i (sense cap resposta encara i noves) o
     * amb l'últim missatge del propi treballador. Si l'últim missatge és de gestió (o l'estat és «esperant el
     * treballador»), la pilota és a l'altre costat i no s'avisa. RRHH, 11-2026: l'avís només si hi ha resposta.
     */
    public static function peraAtendre(array $destinataris)
    {
        return static::with(['missatges:id,incidencia_id,user_id'])
            ->where('estat', 'oberta')->whereIn('destinatari', $destinataris ?: ['rrhh'])->get()
            ->filter(fn ($i) => $i->estat_gestio !== 'esperant' && ($i->estat_gestio === 'nova' || (! $i->missatges->isEmpty()
                && (int) $i->missatges->last()->user_id === (int) $i->user_id)))
            ->values();
    }

    public static function urgenciaPerTipus(string $tipus): string
    {
        return self::URGENCIA_PER_TIPUS[$tipus] ?? 'normal';
    }

    /** Espera una acció de gestió? (mateixa regla que les alertes: nova, o l'últim missatge és del treballador). */
    public function calAtendre(): bool
    {
        if ($this->estat !== 'oberta' || $this->estat_gestio === 'esperant') return false;
        $ultim = $this->missatges->last();

        return $this->estat_gestio === 'nova' || ($ultim && (int) $ultim->user_id === (int) $this->user_id);
    }

    /** Des de quan espera resposta de gestió (null si la pilota no és a gestió). */
    public function esperaDes(): ?\Illuminate\Support\Carbon
    {
        if (! $this->calAtendre()) return null;
        $ultim = $this->missatges->last();

        return $ultim && (int) $ultim->user_id === (int) $this->user_id ? $ultim->created_at : $this->created_at;
    }

    /** Afegeix el que necessita el taulell: espera_des, dies_espera i la urgència efectiva (amb l'escalada). */
    public function ambCalcul(): static
    {
        $des = $this->esperaDes();
        $dies = $des ? (int) $des->diffInDays(now()) : null;
        $nivell = array_search($this->urgencia, self::URGENCIES, true);
        $nivell = $nivell === false ? 1 : $nivell;
        $escalada = $dies !== null && $dies >= self::DIES_ESCALADA && $nivell > 0;
        $this->setAttribute('espera_des', $des?->toIso8601String());
        $this->setAttribute('dies_espera', $dies);
        $this->setAttribute('escalada', $escalada);
        $this->setAttribute('urgencia_efectiva', self::URGENCIES[$escalada ? $nivell - 1 : $nivell]);

        return $this;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function missatges()
    {
        return $this->hasMany(IncidenciaMissatge::class)->orderBy('id');
    }

    public function resolutor()
    {
        return $this->belongsTo(User::class, 'resolta_per');
    }
}
