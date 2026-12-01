<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * V1.2 — État opérationnel d'un agent, enregistré en base.
 *
 * La CONNEXION (session valide + présence technique récente) ne vaut jamais
 * DISPONIBILITÉ : seul l'agent, par une action explicite, passe en DISPONIBLE.
 */
class DisponibiliteAgent extends Model
{
    protected $table = 'disponibilites_agents';

    protected $primaryKey = 'utilisateur_id';

    public $incrementing = false;

    public const CONNECTE_NON_DISPONIBLE = 'connecte_non_disponible';
    public const DISPONIBLE              = 'disponible';
    public const OCCUPE                  = 'occupe';
    public const EN_PAUSE                = 'en_pause';
    public const DECONNECTE              = 'deconnecte';

    public const STATUTS = [self::CONNECTE_NON_DISPONIBLE, self::DISPONIBLE, self::OCCUPE, self::EN_PAUSE, self::DECONNECTE];

    public const LIBELLES = [
        self::CONNECTE_NON_DISPONIBLE => 'Connecté — non disponible',
        self::DISPONIBLE              => 'Disponible',
        self::OCCUPE                  => 'Occupé',
        self::EN_PAUSE                => 'En pause',
        self::DECONNECTE              => 'Déconnecté',
    ];

    protected $fillable = ['utilisateur_id', 'statut', 'guichet_id', 'statut_depuis', 'derniere_presence_at'];

    protected function casts(): array
    {
        return ['statut_depuis' => 'datetime', 'derniere_presence_at' => 'datetime'];
    }

    public function utilisateur(): BelongsTo { return $this->belongsTo(Utilisateur::class)->withTrashed(); }
    public function guichet(): BelongsTo { return $this->belongsTo(Guichet::class); }
}
