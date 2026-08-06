<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PermisCategorie extends Model
{
    protected $table = 'permis_categories';

    protected $fillable = [
        'permis_id',
        'categorie',
        'numero_permis',
        'date_obtention',
        'departement',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            $model->categorie = trim($model->categorie);
        });
    }

    protected function casts(): array
    {
        return [
            'date_obtention' => 'date',
        ];
    }

    public const CATEGORIES = ['A', 'A1', 'B', 'C', 'D', 'E', 'F', 'G'];

    public const DESCRIPTIONS = [
        'A'  => 'Motocyclettes (cylindrée > 50 cm³)',
        'A1' => 'Motocyclettes légères (cylindrée ≤ 125 cm³)',
        'B'  => 'Voitures particulières (PTAC ≤ 3,5 t)',
        'C'  => 'Poids lourds (PTAC > 3,5 t)',
        'D'  => 'Autobus et autocars',
        'E'  => 'Véhicules avec remorque (PTAC > 750 kg)',
        'F'  => 'Tricycles à moteur',
        'G'  => 'Engins agricoles',
    ];

    // ── Accessors ─────────────────────────────────────────────────────────────

    public function getDescriptionAttribute(): string
    {
        return self::DESCRIPTIONS[$this->categorie] ?? $this->categorie;
    }

    // ── Relations ─────────────────────────────────────────────────────────────

    public function permis(): BelongsTo
    {
        return $this->belongsTo(Permis::class);
    }
}
