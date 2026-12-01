<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * V1.2 — Diffusion temps réel tolérante aux pannes : une indisponibilité de
 * Reverb ne doit jamais faire échouer une opération métier (déjà enregistrée
 * en base ; les écrans se resynchronisent par l'API).
 */
final class Diffusion
{
    public static function envoyer(object $evenement): bool
    {
        try {
            broadcast($evenement);
            return true;
        } catch (Throwable $e) {
            Log::warning('Diffusion temps réel ignorée (Reverb indisponible)', [
                'evenement' => $evenement::class,
                'erreur'    => $e->getMessage(),
            ]);
            return false;
        }
    }
}
