<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guichet extends Model
{
    protected $table = 'guichets';

    protected $fillable = ['numero', 'libelle', 'type', 'actif'];

    /** V1.2 — enrolement : rotation de la borne ; information : G07 ; autre : hors borne */
    public const TYPE_ENROLEMENT  = 'enrolement';
    public const TYPE_INFORMATION = 'information';
    public const TYPE_AUTRE       = 'autre';
    public const TYPES = [self::TYPE_ENROLEMENT, self::TYPE_INFORMATION, self::TYPE_AUTRE];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    public function scopeActif($query)
    {
        return $query->where('actif', true)->orderBy('numero');
    }

    // ── Relations ─────────────────────────────────────────────────────────────

    public function dossiers(): HasMany
    {
        return $this->hasMany(Dossier::class);
    }

    public function agents(): HasMany
    {
        return $this->hasMany(Utilisateur::class);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Libellé affiché aux usagers et aux agents. Le code (G01…) reste
     * l'identifiant technique en base.
     *   « G07 » | « Guichet 07 » → « Guichet n°7 » ; CAISSE → « Caisse » ; BIO → « Biométrie ».
     * Idempotent : « Guichet n°7 » → « Guichet n°7 ».
     */
    public static function libellePublic(?string $guichet): string
    {
        $g = trim((string) $guichet);
        if ($g === '') {
            return '';
        }
        if (preg_match('/\d+/', $g, $m)) {
            return 'Guichet n°'.(int) $m[0];
        }
        $k = mb_strtolower(\Illuminate\Support\Str::ascii($g));
        if (str_contains($k, 'cais')) {
            return 'Caisse';
        }
        if (str_contains($k, 'bio')) {
            return 'Biométrie';
        }

        return $g;
    }

    public function getNombreEnAttenteAttribute(): int
    {
        return $this->dossiers()->where('statut', 'en_attente')->count();
    }
}
