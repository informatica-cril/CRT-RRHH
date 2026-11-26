<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TempsExtraJustificacio extends Model
{
    protected $table = 'temps_extra_justificacions';

    protected $fillable = [
        'work_log_id', 'user_id', 'minuts', 'minuts_abans', 'minuts_despres', 'sense_horari', 'horari_previst',
        'hora_fi_prevista', 'hora_fi_declarada', 'motiu', 'explicacio', 'hora_fi_real', 'enviada_at', 'automatica',
    ];

    protected $casts = [
        'minuts' => 'integer', 'minuts_abans' => 'integer', 'minuts_despres' => 'integer',
        'sense_horari' => 'boolean', 'automatica' => 'boolean', 'enviada_at' => 'datetime',
    ];

    protected $appends = ['horari_no_coincideix'];

    /** La persona diu que havia d'acabar a una altra hora que la de l'horari de l'app. */
    public function getHorariNoCoincideixAttribute(): bool
    {
        return $this->hora_fi_declarada && $this->hora_fi_prevista && $this->hora_fi_declarada !== $this->hora_fi_prevista;
    }

    /** Hora de Madrid sense zona, com la resta del fitxatge. */
    protected function serializeDate(\DateTimeInterface $date)
    {
        return $date->format('Y-m-d\TH:i:s.v');
    }

    public function workLog()
    {
        return $this->belongsTo(WorkLog::class);
    }
}
