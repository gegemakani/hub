<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Dossier extends Model
{
    use SoftDeletes;

    protected $table = 'dossiers';

    protected $fillable = [
        'numero_dossier',
        'usager_id',
        'guichet_id',
        'agent_id',
        'type_service',
        'statut',
        'motif_rejet',
        'date_soumission',
    ];

    protected function casts(): array
    {
        return [
            'date_soumission' => 'datetime',
        ];
    }

    // ── Préfixes par type de service ──────────────────────────────────────────

    public const PREFIXES = [
        'carte_grise_nouvelle'  => 'CG-N',
        'carte_grise_duplicata' => 'CG-D',
        'permis_nouveau'        => 'PC-N',
        'permis_duplicata'      => 'PC-D',
    ];

    public const TYPES_LABELS = [
        'carte_grise_nouvelle'  => 'Carte Grise Nouvelle',
        'carte_grise_duplicata' => 'Carte Grise Duplicata',
        'permis_nouveau'        => 'Permis Nouveau',
        'permis_duplicata'      => 'Permis Duplicata',
    ];

    // ── Boot : génération automatique du numéro de dossier ───────────────────

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Dossier $dossier): void {
            if (empty($dossier->numero_dossier)) {
                $dossier->numero_dossier = self::genererNumero($dossier->type_service);
            }
        });
    }

    /**
     * Génère un numéro unique via la séquence PostgreSQL.
     * Format : {PREFIX}-{YYYY}-{NNNNN}
     */
    public static function genererNumero(string $typeService): string
    {
        $prefix   = self::PREFIXES[$typeService] ?? 'DOS';
        $annee    = now()->format('Y');
        $sequence = DB::selectOne('SELECT nextval(\'seq_dossier_numero\') AS val')->val;

        return sprintf('%s-%s-%05d', $prefix, $annee, $sequence);
    }

    // ── Accessors ─────────────────────────────────────────────────────────────

    public function getTypeServiceLabelAttribute(): string
    {
        return self::TYPES_LABELS[$this->type_service] ?? $this->type_service;
    }

    public function getStatutLabelAttribute(): string
    {
        return match ($this->statut) {
            'en_attente' => 'En attente',
            'valide'     => 'Validé',
            'rejete'     => 'Rejeté',
            default      => $this->statut,
        };
    }

    public function getEstPermisAttribute(): bool
    {
        return in_array($this->type_service, ['permis_nouveau', 'permis_duplicata']);
    }

    public function getEstCarteGriseAttribute(): bool
    {
        return in_array($this->type_service, ['carte_grise_nouvelle', 'carte_grise_duplicata']);
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    public function scopeEnAttente(Builder $query): Builder
    {
        return $query->where('statut', 'en_attente');
    }

    public function scopeValide(Builder $query): Builder
    {
        return $query->where('statut', 'valide');
    }

    public function scopeRejete(Builder $query): Builder
    {
        return $query->where('statut', 'rejete');
    }

    public function scopeSearch(Builder $query, string $terme): Builder
    {
        return $query->where(function (Builder $q) use ($terme) {
            $q->where('numero_dossier', 'ilike', "%{$terme}%")
              ->orWhereHas('usager', fn (Builder $u) =>
                  $u->where('nom',    'ilike', "%{$terme}%")
                    ->orWhere('prenom', 'ilike', "%{$terme}%")
                    ->orWhere('numero_cni', 'ilike', "%{$terme}%")
              );
        });
    }

    public function scopeParAgent(Builder $query, int $agentId): Builder
    {
        return $query->where('agent_id', $agentId);
    }

    // ── Relations ─────────────────────────────────────────────────────────────

    public function usager(): BelongsTo
    {
        return $this->belongsTo(Usager::class);
    }

    public function guichet(): BelongsTo
    {
        return $this->belongsTo(Guichet::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'agent_id');
    }

    public function validation(): HasOne
    {
        return $this->hasOne(Validation::class);
    }

    public function remises(): HasMany
    {
        return $this->hasMany(Remise::class);
    }

    public function remise(): HasOne
    {
        return $this->hasOne(Remise::class)->latestOfMany();
    }

    public function remiseProvisoire(): HasOne
    {
        return $this->hasOne(Remise::class)->where('type_remise', 'provisoire');
    }

    public function remiseDefinitive(): HasOne
    {
        return $this->hasOne(Remise::class)->where('type_remise', 'definitif');
    }

    public function carteGrise(): HasOne
    {
        return $this->hasOne(CarteGrise::class);
    }

    public function permis(): HasOne
    {
        return $this->hasOne(Permis::class);
    }

    public function reouvertures(): HasMany
    {
        return $this->hasMany(Reouverture::class);
    }

    public function appels(): HasMany
    {
        return $this->hasMany(Appel::class);
    }

    /** Dernier appel vers un guichet (file d'attente) */
    public function dernierAppel(): HasOne
    {
        return $this->hasOne(Appel::class)->latestOfMany();
    }

    /** Dernière réouverture */
    public function derniereReouverture(): HasOne
    {
        return $this->hasOne(Reouverture::class)->latestOfMany();
    }
}
