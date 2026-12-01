<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entrée du journal d'audit. Les entrées ne sont jamais modifiées ni supprimées
 * par l'application (journal en ajout seul).
 */
class JournalAudit extends Model
{
    protected $table = 'journal_audit';

    public const UPDATED_AT = null;

    protected $fillable = [
        'utilisateur_id',
        'role',
        'action',
        'methode',
        'route',
        'url',
        'cible_type',
        'cible_id',
        'statut_http',
        'donnees',
        'ip',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'donnees'    => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class)->withTrashed();
    }
}
