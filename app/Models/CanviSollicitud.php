<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Proposta d'una persona de domiciliària per canviar de zona o d'horari. */
class CanviSollicitud extends Model
{
    protected $table = 'canvi_sollicituds';

    public const TIPUS = ['zona', 'horari'];
    public const TREBALLS_AMB_ZONA = ['DOMICILIARIA', 'DOMICILIARIA_VALLES', 'DOMICILIARIA_AMBULATORIA'];

    protected $fillable = ['user_id', 'tipus', 'proposta', 'abans', 'motiu', 'data_efecte', 'estat', 'resolta_per', 'resolta_at', 'resposta', 'vist_treballador_at'];

    protected $casts = ['proposta' => 'array', 'abans' => 'array', 'data_efecte' => 'date:Y-m-d', 'resolta_at' => 'datetime', 'vist_treballador_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function resolutor()
    {
        return $this->belongsTo(User::class, 'resolta_per');
    }
}
