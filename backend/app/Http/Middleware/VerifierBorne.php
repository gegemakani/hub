<?php

namespace App\Http\Middleware;

use App\Models\Borne;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * V1.2 — Authentifie une borne d'accueil par sa clé d'appareil
 * (en-tête X-Borne-Cle). Seule l'empreinte SHA-256 est connue du serveur.
 * Une borne inconnue, désactivée ou révoquée ne peut rien créer.
 */
class VerifierBorne
{
    public function handle(Request $request, Closure $next): Response
    {
        $borne = Borne::parCle($request->header('X-Borne-Cle'));
        if (! $borne) {
            return response()->json(['message' => 'Borne non reconnue. Contactez l\'administrateur.'], 401);
        }

        // Une mise à jour par minute au plus
        if (! $borne->derniere_utilisation_at || $borne->derniere_utilisation_at->lt(now()->subMinute())) {
            $borne->forceFill(['derniere_utilisation_at' => now()])->save();
        }
        $request->attributes->set('borne', $borne);

        return $next($request);
    }
}
