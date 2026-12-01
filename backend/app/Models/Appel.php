<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Appel d'un usager vers un guichet (écran file d'attente).
 * Persisté en base pour que la file survive aux rechargements,
 * reconnexions et changements de date.
 */
class Appel extends Model
{
    protected $table = 'appels';

    public const ORIGINE_APPEL      = 'appel';
    public const ORIGINE_IMPRESSION = 'impression';
    public const ORIGINE_REJET      = 'rejet';

    protected $fillable = [
        'dossier_id',
        'preenregistrement_id',   // V1.2 : appel d'une demande de la borne (avant création du dossier)
        'utilisateur_id',
        'guichet',
        'origine',
        'called_at',
    ];

    protected function casts(): array
    {
        return [
            'called_at' => 'datetime',
        ];
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function preenregistrement(): BelongsTo
    {
        return $this->belongsTo(Preenregistrement::class);
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class);
    }
}
