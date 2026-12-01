<?php

namespace App\Http\Middleware;

use App\Services\JournalAuditService;
use App\Services\SessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte désactivé (ou archivé) pendant qu'une session est ouverte perd
 * immédiatement l'accès : sessions et jetons révoqués, réponse 401.
 */
class VerifierCompteActif
{
    public function __construct(private readonly SessionService $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = $request->user();

        if ($utilisateur && (! $utilisateur->actif || $utilisateur->trashed())) {
            $this->sessions->revoquerTout($utilisateur);
            app(\App\Services\DisponibiliteService::class)->deconnexion($utilisateur, \App\Models\HistoriqueDisponibilite::ADMINISTRATEUR, motif: 'Compte inactif');

            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
            }

            JournalAuditService::enregistrer($request, 'auth.compte_inactif_rejete', [], $utilisateur, 'Utilisateur', $utilisateur->id, 401);

            return response()->json(['message' => 'Compte désactivé. Contactez l\'administrateur.'], 401);
        }

        return $next($request);
    }
}
