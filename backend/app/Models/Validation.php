<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Validation extends Model
{
    protected $table = 'validations';

    protected $fillable = [
        'dossier_id',
        'superviseur_id',
        'decision',
        'commentaire',
        'date_validation',
    ];

    protected function casts(): array
    {
        return [
            'date_validation' => 'datetime',
        ];
    }

    // ── Accessors ─────────────────────────────────────────────────────────────

    public function getDecisionLabelAttribute(): string
    {
        return match ($this->decision) {
            'valide' => 'Validé',
            'rejete' => 'Rejeté',
            default  => $this->decision,
        };
    }

    public function getEstValideAttribute(): bool
    {
        return $this->decision === 'valide';
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    public function scopeValides(Builder $query): Builder
    {
        return $query->where('decision', 'valide');
    }

    public function scopeRejetes(Builder $query): Builder
    {
        return $query->where('decision', 'rejete');
    }

    // ── Relations ─────────────────────────────────────────────────────────────

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function superviseur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'superviseur_id');
    }
}
