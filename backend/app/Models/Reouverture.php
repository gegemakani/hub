<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reouverture extends Model
{
    protected $table = 'reouvertures';

    protected $fillable = [
        'dossier_id',
        'superviseur_id',
        'raison',
        'preuve_image',
        'preuve_disque',
        'date_reouverture',
    ];

    protected function casts(): array
    {
        return [
            'date_reouverture' => 'datetime',
        ];
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function superviseur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'superviseur_id');
    }
}
