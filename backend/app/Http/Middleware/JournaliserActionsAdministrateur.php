<?php

namespace App\Http\Middleware;

use App\Services\JournalAuditService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Journal d'audit des requêtes authentifiées.
 *
 * - ADMINISTRATEUR (V1.1) : toutes les écritures + les consultations sensibles.
 * - TOUS LES RÔLES (V1.2) : consultations de données personnelles (fiche usager,
 *   recherche d'usagers, dossier, pièce justificative, PDF, doublons) et
 *   tentatives d'accès refusées (401 / 403).
 *
 * Données enregistrées : agent, rôle, action, cible, date, IP, résultat HTTP.
 * Jamais de mot de passe ni de jeton (voir JournalAuditService::chargeUtile).
 * L'écriture a lieu dans terminate(), après l'envoi de la réponse.
 */
class JournaliserActionsAdministrateur
{
    /** Consultations tracées pour TOUS les rôles. */
    private const CONSULTATIONS_SENSIBLES = [
        'dossiers.show',
        'dossiers.pdf',
        'dossiers.doublons',
        'dossiers.reouvertures.preuve',
        'usagers.show',
    ];

    /** Consultations supplémentaires tracées pour l'administrateur. */
    private const LECTURES_ADMIN = [
        'admin.statistiques.index',
        'admin.statistiques.export',
        'admin.journal.index',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $user = $request->user();
        if (! $user) {
            return;
        }

        $routeName = $request->route()?->getName();
        $statut    = $response->getStatusCode();
        $ecriture  = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        $admin     = $user->isAdministrateur();

        $consultation = in_array($routeName, self::CONSULTATIONS_SENSIBLES, true)
            || ($routeName === 'usagers.index' && $request->filled('search'))
            || ($admin && in_array($routeName, self::LECTURES_ADMIN, true));

        $refus = in_array($statut, [401, 403], true);

        // Les connexions / déconnexions sont journalisées par AuthController
        if (in_array($routeName, ['auth.logout', 'auth.me'], true)) {
            return;
        }

        if (! ($admin && $ecriture) && ! $consultation && ! $refus) {
            return;
        }

        [$cibleType, $cibleId] = JournalAuditService::cible($request);

        JournalAuditService::enregistrer(
            request: $request,
            action: ($refus ? 'acces_refuse:' : '') . ($routeName ?? strtolower($request->method()) . ':' . $request->path()),
            donnees: $ecriture ? JournalAuditService::chargeUtile($request) : $request->query(),
            utilisateur: $user,
            cibleType: $cibleType,
            cibleId: $cibleId,
            statutHttp: $statut,
        );
    }
}
