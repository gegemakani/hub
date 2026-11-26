<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** V1.2 — Historique (ajout seul) des événements d'une demande préenregistrée. */
class PreenregistrementEvenement extends Model
{
    protected $table = 'preenregistrement_evenements';

    public const UPDATED_AT = null;

    protected $fillable = ['preenregistrement_id', 'ancien_statut', 'nouveau_statut', 'evenement', 'auteur_id', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'auteur_id')->withTrashed();
    }
}
