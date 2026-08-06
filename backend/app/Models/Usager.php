<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Usager extends Model
{
    use SoftDeletes;

    protected $table = 'usagers';

    protected $fillable = [
        'nom',
        'prenom',
        'date_naissance',
        'lieu_naissance',
        'nationalite',
        'adresse',
        'profession',
        'telephone',
        'numero_cni',
    ];

    protected function casts(): array
    {
        return [
            'date_naissance' => 'date',
        ];
    }

    // ── Accessors ─────────────────────────────────────────────────────────────

    public function getNomCompletAttribute(): string
    {
        return $this->prenom ? "{$this->prenom} {$this->nom}" : $this->nom;
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    /**
     * Recherche full-text sur nom, prénom, CNI.
     */
    public function scopeSearch(Builder $query, string $terme): Builder
    {
        return $query->where(function (Builder $q) use ($terme) {
            $q->where('nom',        'ilike', "%{$terme}%")
              ->orWhere('prenom',   'ilike', "%{$terme}%")
              ->orWhere('numero_cni', 'ilike', "%{$terme}%")
              ->orWhere('telephone', 'ilike', "%{$terme}%");
        });
    }

    // ── Relations ─────────────────────────────────────────────────────────────

    public function dossiers(): HasMany
    {
        return $this->hasMany(Dossier::class);
    }
}
