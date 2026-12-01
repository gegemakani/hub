<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** V1.2 — Historique (ajout seul) des changements de disponibilité. */
class HistoriqueDisponibilite extends Model
{
    protected $table = 'historique_disponibilites';

    public const UPDATED_AT = null;

    // Origine du changement
    public const AGENT            = 'agent';
    public const CONNEXION        = 'connexion';
    public const DECONNEXION      = 'deconnexion';
    public const PRESENCE_EXPIREE = 'presence_expiree';
    public const ADMINISTRATEUR   = 'administrateur';
    public const PRISE_EN_CHARGE  = 'prise_en_charge';
    public const FIN_TRAITEMENT   = 'fin_traitement';

    protected $fillable = ['utilisateur_id', 'ancien_statut', 'nouveau_statut', 'guichet_id', 'origine', 'motif', 'auteur_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function utilisateur(): BelongsTo { return $this->belongsTo(Utilisateur::class)->withTrashed(); }
    public function auteur(): BelongsTo { return $this->belongsTo(Utilisateur::class, 'auteur_id')->withTrashed(); }
    public function guichet(): BelongsTo { return $this->belongsTo(Guichet::class); }
}
