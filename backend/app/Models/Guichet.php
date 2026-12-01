<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guichet extends Model
{
    protected $table = 'guichets';

    protected $fillable = ['numero', 'libelle', 'type', 'actif'];

    /** V1.2 — enrolement : rotation de la borne ; information : G07 ; autre : hors borne */
    public const TYPE_ENROLEMENT  = 'enrolement';
    public const TYPE_INFORMATION = 'information';
    public const TYPE_AUTRE       = 'autre';
    public const TYPES = [self::TYPE_ENROLEMENT, self::TYPE_INFORMATION, self::TYPE_AUTRE];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    public function scopeActif($query)
    {
        return $query->where('actif', true)->orderBy('numero');
    }

    // ── Relations ─────────────────────────────────────────────────────────────

    public function dossiers(): HasMany
    {
        return $this->hasMany(Dossier::class);
    }

    public function agents(): HasMany
    {
        return $this->hasMany(Utilisateur::class);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    public function getNombreEnAttenteAttribute(): int
    {
        return $this->dossiers()->where('statut', 'en_attente')->count();
    }
}
