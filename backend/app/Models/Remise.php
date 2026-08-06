<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Remise extends Model
{
    protected $table = 'remises';

    protected $fillable = [
        'dossier_id',
        'type_remise',
        'agent_id',
        'reference_document',
        'observations',
        'nom_recepteur',
        'telephone_recepteur',
        'date_remise',
    ];

    protected function casts(): array
    {
        return [
            'date_remise' => 'datetime',
        ];
    }

    // ── Accessors ─────────────────────────────────────────────────────────────

    public function getTypeRemiseLabelAttribute(): string
    {
        return match ($this->type_remise) {
            'provisoire' => 'Provisoire (récépissé)',
            'definitif'  => 'Définitif (document officiel)',
            default      => $this->type_remise,
        };
    }

    public function getEstDefinitifAttribute(): bool
    {
        return $this->type_remise === 'definitif';
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    public function scopeProvisoires(Builder $query): Builder
    {
        return $query->where('type_remise', 'provisoire');
    }

    public function scopeDefinitifs(Builder $query): Builder
    {
        return $query->where('type_remise', 'definitif');
    }

    // ── Relations ─────────────────────────────────────────────────────────────

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'agent_id');
    }
}
