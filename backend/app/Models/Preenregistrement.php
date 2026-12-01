<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * V1.2 — Demande préenregistrée à la borne d'accueil.
 *
 * Objet métier DISTINCT du dossier officiel : la borne ne crée jamais de
 * dossier. Le guichetier vérifie les informations, constitue la fiche
 * usager et crée le dossier ; la demande passe alors à TRAITÉE.
 *
 * L'identifiant technique (id / reference) n'est jamais présenté à
 * l'usager comme un numéro de passage : les appels se font par le nom.
 */
class Preenregistrement extends Model
{
    protected $table = 'preenregistrements';

    // ── Cycle de vie ─────────────────────────────────────────────────────────
    public const EN_ATTENTE = 'en_attente_affectation';
    public const AFFECTEE   = 'affectee';
    public const EN_COURS   = 'en_cours';
    public const APPELEE    = 'appelee';
    public const TRAITEE    = 'traitee';
    public const ANNULEE    = 'annulee';
    public const ABANDONNEE = 'abandonnee';

    public const STATUTS = [self::EN_ATTENTE, self::AFFECTEE, self::EN_COURS, self::APPELEE, self::TRAITEE, self::ANNULEE, self::ABANDONNEE];

    /** Statuts dans lesquels la demande est encore « vivante » */
    public const ACTIFS = [self::EN_ATTENTE, self::AFFECTEE, self::EN_COURS, self::APPELEE];

    /** Transitions autorisées (statut actuel → statuts possibles) */
    public const TRANSITIONS = [
        self::EN_ATTENTE => [self::AFFECTEE, self::ANNULEE, self::ABANDONNEE],
        self::AFFECTEE   => [self::EN_COURS, self::APPELEE, self::EN_ATTENTE, self::AFFECTEE, self::ANNULEE, self::ABANDONNEE],
        self::APPELEE    => [self::EN_COURS, self::APPELEE, self::TRAITEE, self::EN_ATTENTE, self::AFFECTEE, self::ANNULEE, self::ABANDONNEE],
        self::EN_COURS   => [self::APPELEE, self::TRAITEE, self::AFFECTEE, self::ANNULEE, self::ABANDONNEE],
        self::TRAITEE    => [],
        self::ANNULEE    => [],
        self::ABANDONNEE => [],
    ];

    public const SERVICES  = ['permis' => 'Permis de conduire', 'carte_grise' => 'Carte grise'];
    public const TYPES     = ['nouveau' => 'Nouveau', 'duplicata' => 'Duplicata'];
    public const MOTIFS    = ['deterioration' => 'Détérioration', 'perte' => 'Perte', 'vol' => 'Vol', 'autre' => 'Autre'];
    public const CIVILITES = ['monsieur' => 'Monsieur', 'madame' => 'Madame'];

    protected $fillable = [
        'reference', 'civilite', 'nom', 'prenom', 'telephone', 'adresse',
        'service', 'type_demande', 'motif_duplicata', 'motif_precision',
        'statut', 'guichet_id', 'agent_id', 'borne_id', 'usager_id', 'dossier_id',
        'affectee_at', 'prise_en_charge_at', 'traitee_at', 'traitee_par',
        'a_reaffecter', 'nb_appels', 'dernier_appel_at',
    ];

    protected function casts(): array
    {
        return [
            'affectee_at'        => 'datetime',
            'prise_en_charge_at' => 'datetime',
            'traitee_at'         => 'datetime',
            'dernier_appel_at'   => 'datetime',
            'a_reaffecter'       => 'boolean',
            'nb_appels'          => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $p) {
            $p->reference ??= (string) Str::uuid();
        });
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    public function peutPasserA(string $statut): bool
    {
        return in_array($statut, self::TRANSITIONS[$this->statut] ?? [], true);
    }

    public function estActive(): bool
    {
        return in_array($this->statut, self::ACTIFS, true);
    }

    /** Type de service du dossier officiel correspondant */
    public function typeServiceDossier(): string
    {
        return match ([$this->service, $this->type_demande]) {
            ['permis', 'nouveau']        => 'permis_nouveau',
            ['permis', 'duplicata']      => 'permis_duplicata',
            ['carte_grise', 'nouveau']   => 'carte_grise_nouvelle',
            ['carte_grise', 'duplicata'] => 'carte_grise_duplicata',
        };
    }

    /** Nom annoncé : « Monsieur Jean DUPONT » (jamais de numéro) */
    public function nomAnnonce(): string
    {
        return trim(($this->civiliteLibelle() ?? '') . " {$this->prenom} {$this->nom}");
    }

    public function nomAffiche(): string
    {
        return trim("{$this->prenom} {$this->nom}");
    }

    /** Texte repris dans le champ « motif du duplicata » du formulaire officiel */
    public function motifTexte(): ?string
    {
        if ($this->type_demande !== 'duplicata' || ! $this->motif_duplicata) {
            return null;
        }
        $libelle = self::MOTIFS[$this->motif_duplicata] ?? $this->motif_duplicata;

        return $this->motif_duplicata === 'autre' && $this->motif_precision
            ? "{$libelle} : {$this->motif_precision}"
            : $libelle;
    }

    public function civiliteLibelle(): ?string
    {
        return self::CIVILITES[$this->civilite] ?? null;
    }

    // ── Relations ────────────────────────────────────────────────────────────

    public function guichet(): BelongsTo { return $this->belongsTo(Guichet::class); }
    public function agent(): BelongsTo { return $this->belongsTo(Utilisateur::class, 'agent_id')->withTrashed(); }
    public function borne(): BelongsTo { return $this->belongsTo(Borne::class); }
    public function usager(): BelongsTo { return $this->belongsTo(Usager::class); }
    public function dossier(): BelongsTo { return $this->belongsTo(Dossier::class); }
    public function traiteePar(): BelongsTo { return $this->belongsTo(Utilisateur::class, 'traitee_par')->withTrashed(); }
    public function evenements(): HasMany { return $this->hasMany(PreenregistrementEvenement::class)->orderBy('id'); }
    public function affectations(): HasMany { return $this->hasMany(Affectation::class)->orderBy('id'); }
    public function appels(): HasMany { return $this->hasMany(Appel::class)->orderBy('called_at'); }
}
