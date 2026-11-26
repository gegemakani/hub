<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Guichet;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Utilisateur extends Authenticatable
{
    use HasApiTokens, Notifiable, SoftDeletes;

    protected $table = 'utilisateurs';

    public const ROLES = [
        'administrateur' => 'Administrateur',
        'guichetier'     => 'Guichetier',
        'validateur'     => 'Validateur',
        'superviseur'    => 'Superviseur',
        'appelant'       => 'Appelant',
    ];

    protected $fillable = [
        'nom', 'prenom', 'email', 'password', 'role', 'guichet_id', 'actif',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'actif'             => 'boolean',
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
        ];
    }

    // ── Accessors ─────────────────────────────────────────────────────────────

    public function getNomCompletAttribute(): string
    {
        return $this->prenom ? "{$this->prenom} {$this->nom}" : $this->nom;
    }

    public function getRoleLibelleAttribute(): string
    {
        return self::ROLES[$this->normalizedRole()] ?? $this->role;
    }

    protected function normalizedRole(): string
    {
        return strtolower(trim((string) $this->role));
    }

    // ── Helpers de rôle ───────────────────────────────────────────────────────

    public function isAdministrateur(): bool { return $this->normalizedRole() === 'administrateur'; }
    public function isGuichetier(): bool     { return $this->normalizedRole() === 'guichetier'; }
    public function isValidateur(): bool     { return $this->normalizedRole() === 'validateur'; }
    public function isSuperviseur(): bool    { return $this->normalizedRole() === 'superviseur'; }
    public function isAppelant(): bool       { return $this->normalizedRole() === 'appelant'; }

    /** Peut valider / rejeter / modifier des dossiers */
    public function peutValider(): bool
    {
        return in_array($this->normalizedRole(), ['validateur', 'superviseur', 'administrateur']);
    }

    /** Peut imprimer les titres (superviseur et administrateur) */
    public function peutImprimerPdf(): bool
    {
        return in_array($this->normalizedRole(), ['superviseur', 'administrateur']);
    }

    /** Peut créer un dossier (enrôlement au guichet) */
    public function peutCreerDossier(): bool
    {
        return in_array($this->normalizedRole(), ['guichetier', 'superviseur', 'administrateur']);
    }

    /** Peut modifier un dossier quel que soit son statut */
    public function peutModifierToutStatut(): bool
    {
        return in_array($this->normalizedRole(), ['superviseur', 'administrateur']);
    }

    /** Peut enregistrer les remises provisoires et définitives */
    public function peutGererRemises(): bool
    {
        return in_array($this->normalizedRole(), ['superviseur', 'administrateur']);
    }

    /** Peut consulter les rapports d'activité */
    public function peutConsulterRapports(): bool
    {
        return in_array($this->normalizedRole(), ['superviseur', 'administrateur']);
    }

    /** Peut choisir librement le guichet (création de dossier, appel) */
    public function peutChoisirGuichet(): bool
    {
        return in_array($this->normalizedRole(), ['superviseur', 'administrateur']);
    }

    /** Peut réouvrir un dossier rejeté (superviseur uniquement) */
    public function peutReouvrir(): bool
    {
        return $this->normalizedRole() === 'superviseur';
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    public function scopeActif($query)
    {
        return $query->where('actif', true);
    }

    public function scopeGuichetiers($query)
    {
        return $query->where('role', 'guichetier');
    }

    public function scopeValidateurs($query)
    {
        return $query->where('role', 'validateur');
    }

    public function scopeSuperviseurs($query)
    {
        return $query->where('role', 'superviseur');
    }

    // ── Relations ─────────────────────────────────────────────────────────────

    /** V1.2 — état de disponibilité métier (distinct de la connexion) */
    public function disponibilite(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(DisponibiliteAgent::class, 'utilisateur_id');
    }

    public function guichet(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Guichet::class);
    }

    public function dossiers(): HasMany
    {
        return $this->hasMany(Dossier::class, 'agent_id');
    }

    public function validations(): HasMany
    {
        return $this->hasMany(Validation::class, 'superviseur_id');
    }

    public function remises(): HasMany
    {
        return $this->hasMany(Remise::class, 'agent_id');
    }

    public function reouvertures(): HasMany
    {
        return $this->hasMany(Reouverture::class, 'superviseur_id');
    }
}
