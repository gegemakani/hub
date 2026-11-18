<?php

namespace App\Http\Middleware;

use App\Services\JournalAuditService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trace dans le journal d'audit TOUTES les opérations effectuées par un
 * administrateur : requêtes d'écriture (POST, PUT, PATCH, DELETE) et
 * consultations sensibles (impression, exports, statistiques, rapports).
 *
 * L'écriture a lieu dans terminate(), après l'envoi de la réponse :
 * aucun impact sur le temps de réponse.
 */
class JournaliserActionsAdministrateur
{
    /** Routes GET journalisées en plus des écritures. */
    private const LECTURES_SENSIBLES = [
        'dossiers.show',
        'dossiers.pdf',
        'dossiers.doublons',
        'usagers.show',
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
        if (! $user || ! $user->isAdministrateur()) {
            return;
        }

        $routeName = $request->route()?->getName();
        $ecriture  = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);

        // Consultations de données personnelles / exports : tracées aussi
        $lectureTracee = in_array($routeName, self::LECTURES_SENSIBLES, true);

        if (! $ecriture && ! $lectureTracee) {
            return;
        }

        [$cibleType, $cibleId] = JournalAuditService::cible($request);

        JournalAuditService::enregistrer(
            request: $request,
            action: $routeName ?? strtolower($request->method()) . ':' . $request->path(),
            donnees: $ecriture ? JournalAuditService::chargeUtile($request) : $request->query(),
            utilisateur: $user,
            cibleType: $cibleType,
            cibleId: $cibleId,
            statutHttp: $response->getStatusCode(),
        );
    }
}
