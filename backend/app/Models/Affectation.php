<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** V1.2 — Affectation d'une demande à un guichet (historique conservé). */
class Affectation extends Model
{
    protected $table = 'affectations';

    public const UPDATED_AT = null;

    public const MODE_AUTOMATIQUE   = 'automatique';
    public const MODE_REAFFECTATION = 'reaffectation';

    protected $fillable = ['preenregistrement_id', 'guichet_id', 'agent_id', 'mode', 'motif', 'auteur_id', 'fin_at'];

    protected function casts(): array
    {
        return ['fin_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function guichet(): BelongsTo { return $this->belongsTo(Guichet::class); }
    public function agent(): BelongsTo { return $this->belongsTo(Utilisateur::class, 'agent_id')->withTrashed(); }
    public function auteur(): BelongsTo { return $this->belongsTo(Utilisateur::class, 'auteur_id')->withTrashed(); }
}
