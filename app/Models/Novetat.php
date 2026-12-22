<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Novetat extends Model
{
    /** Grups per modalitat de feina (només treballadors). Els mixtos són domiciliària i ambulatòria alhora. */
    public const MODALITATS = [
        'domi' => ['DOMICILIARIA', 'DOMICILIARIA_VALLES', 'DOMICILIARIA_AMBULATORIA'],
        'domi_bcn' => ['DOMICILIARIA'],
        'domi_valles' => ['DOMICILIARIA_VALLES'],
        'ambu' => ['AMBULATORIA', 'DOMICILIARIA_AMBULATORIA'],
    ];

    public const PER = ['tothom', 'gestio', 'treballador', 'domi', 'domi_bcn', 'domi_valles', 'ambu'];

    /** Els destinataris que inclouen aquesta persona. */
    public static function perA(User $user): array
    {
        if ($user->role !== 'worker') {
            return ['tothom', 'gestio'];
        }
        $seus = array_keys(array_filter(self::MODALITATS, fn ($tipus) => in_array($user->work_type, $tipus, true)));

        return array_merge(['tothom', 'treballador'], $seus);
    }

    protected $table = 'novetats';

    protected $fillable = ['autor_id', 'per', 'text', 'retirada_at'];

    protected $casts = ['retirada_at' => 'datetime'];

    public function autor()
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
