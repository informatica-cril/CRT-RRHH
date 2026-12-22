<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Novetat extends Model
{
    public const PER = ['tothom', 'gestio', 'treballador'];

    protected $table = 'novetats';

    protected $fillable = ['autor_id', 'per', 'text', 'retirada_at'];

    protected $casts = ['retirada_at' => 'datetime'];

    public function autor()
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
