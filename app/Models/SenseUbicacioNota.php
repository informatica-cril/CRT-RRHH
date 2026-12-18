<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SenseUbicacioNota extends Model
{
    protected $table = 'sense_ubicacio_notes';

    protected $fillable = ['work_log_id', 'autor_id', 'tipus', 'causa', 'nota'];

    public function autor()
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
