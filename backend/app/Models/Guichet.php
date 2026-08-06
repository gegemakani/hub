<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guichet extends Model
{
    protected $table = 'guichets';

    protected $fillable = ['numero', 'libelle', 'actif'];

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

    // ── Helpers ───────────────────────────────────────────────────────────────

    public function getNombreEnAttenteAttribute(): int
    {
        return $this->dossiers()->where('statut', 'en_attente')->count();
    }
}
