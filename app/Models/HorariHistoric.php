<?php

namespace App\Models;

use App\Services\HorariDia;
use Illuminate\Database\Eloquent\Model;

/** L'horari que una persona tenia fins a `fins` (inclòs). El llegeix App\Services\HorariDia. */
class HorariHistoric extends Model
{
    protected $table = 'horari_historic';

    protected $fillable = ['user_id', 'fins', 'work_schedule_id', 'nom', 'days', 'rotacio', 'creat_per'];

    protected $casts = ['days' => 'array', 'rotacio' => 'array'];

    protected static function booted(): void
    {
        static::saved(fn () => HorariDia::oblida());
        static::deleted(fn () => HorariDia::oblida());
    }

    /** La data sense hora ni zona, tal com és a la base de dades. */
    public function finsDia(): string
    {
        return substr((string) $this->getRawOriginal('fins'), 0, 10);
    }
}
