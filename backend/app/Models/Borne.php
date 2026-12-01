<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * V1.2 — Borne d'accueil enregistrée. La clé d'appareil n'est jamais stockée :
 * seule son empreinte SHA-256 l'est.
 */
class Borne extends Model
{
    protected $table = 'bornes';

    protected $fillable = ['nom', 'cle_hash', 'cle_apercu', 'active', 'derniere_utilisation_at', 'cree_par', 'revoquee_at'];

    protected $hidden = ['cle_hash'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'derniere_utilisation_at' => 'datetime', 'revoquee_at' => 'datetime'];
    }

    public static function empreinte(string $cle): string
    {
        return hash('sha256', $cle);
    }

    /** Borne active correspondant à la clé présentée, ou null */
    public static function parCle(?string $cle): ?self
    {
        if (! $cle || strlen($cle) < 32 || strlen($cle) > 128) {
            return null;
        }
        $borne = self::where('cle_hash', self::empreinte($cle))->first();

        return ($borne && $borne->active && ! $borne->revoquee_at) ? $borne : null;
    }
}
