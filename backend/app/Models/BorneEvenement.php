<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V1.2 — Événement statistique de la borne (ex. : demande d'information orientée vers G07). */
class BorneEvenement extends Model
{
    protected $table = 'borne_evenements';

    public const UPDATED_AT = null;

    protected $fillable = ['borne_id', 'type', 'guichet_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
