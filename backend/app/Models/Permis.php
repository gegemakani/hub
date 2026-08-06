<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Permis extends Model
{
    protected $table = 'permis';

    protected $fillable = [
        'dossier_id',
        'ancien_numero_permis',
        'motif_duplicata',
        'codification',
    ];

    // ── Accessors ─────────────────────────────────────────────────────────────

    public function getListeCategoriesAttribute(): string
    {
        return $this->categories->pluck('categorie')->implode(', ');
    }

    // ── Relations ─────────────────────────────────────────────────────────────

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(PermisCategorie::class)->orderBy('categorie');
    }
}
