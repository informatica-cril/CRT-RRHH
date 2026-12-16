<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id', 'action', 'entity_type',
        'entity_id', 'description',
        'ip_address', 'user_agent', 'ubicacio', 'permis_ubicacio',
    ];

    protected $casts = ['ubicacio' => 'boolean'];

    /** Marca/model/navegador deduïts de l'user agent i el centre deduït de la IP (no es desa res més). */
    protected $appends = ['dispositiu', 'centre'];

    protected static function booted(): void
    {
        static::creating(function (AuditLog $log) {
            try {
                // Estat del permís de ubicació que informa el navegador (granted / denied / prompt). Només l'estat.
                $perm = request()->input('perm_ubicacio');
                // Només a l'inici de sessió i als fitxatges: un sol login genera diverses files i no han de comptar totes.
                if (! $log->permis_ubicacio && in_array($log->action, ['LOGIN', 'FITXATGE_ENTRADA', 'FITXATGE_SORTIDA'], true)
                    && is_string($perm) && in_array($perm, ['granted', 'denied', 'prompt'], true)) {
                    $log->permis_ubicacio = $perm;
                }
            } catch (\Throwable $e) {
                // l'auditoria mai ha de bloquejar el flux
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getDispositiuAttribute(): array
    {
        return \App\Support\DispositiuInfo::analitza($this->user_agent);
    }

    public function getCentreAttribute(): ?string
    {
        return \App\Support\CentreIp::de($this->ip_address);
    }
}
