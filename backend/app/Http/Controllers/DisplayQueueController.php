<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DisplayQueueController extends Controller
{
    /**
     * GET /api/display/queue/recent
     *
     * Appels en cours pour l'écran de la salle d'attente (filet de sécurité du WebSocket).
     *
     * V1.1 — calculé depuis la base (table appels), et non plus depuis un cache
     * journalier : l'écran retrouve les appels après rechargement et après minuit.
     * Un dossier reste affiché tant que :
     *   - il est validé et n'a fait l'objet d'AUCUNE remise (provisoire ou définitive) ;
     *   - ou il a été convoqué après rejet le jour même et est toujours rejeté.
     */
    public function index(Request $request): JsonResponse
    {
        $limit = max(1, min((int) $request->query('limit', 15), 50));

        $rows = DB::select("
            SELECT * FROM (
                SELECT DISTINCT ON (a.dossier_id)
                    a.dossier_id,
                    d.numero_dossier AS numero,
                    trim(concat(u.prenom, ' ', u.nom)) AS nom,
                    a.guichet,
                    a.called_at,
                    a.origine,
                    d.statut
                FROM appels a
                JOIN dossiers d ON d.id = a.dossier_id AND d.deleted_at IS NULL
                LEFT JOIN usagers u ON u.id = d.usager_id
                ORDER BY a.dossier_id, a.called_at DESC, a.id DESC
            ) dernier
            WHERE (
                    dernier.statut = 'valide'
                AND NOT EXISTS (
                    SELECT 1 FROM remises r
                    WHERE r.dossier_id = dernier.dossier_id
                )
            ) OR (
                    dernier.origine = 'rejet'
                AND dernier.statut = 'rejete'
                AND dernier.called_at >= ?
            )
            ORDER BY dernier.called_at DESC
            LIMIT ?
        ", [now()->startOfDay(), $limit]);

        return response()->json([
            'data' => array_map(fn ($r) => [
                'numero'    => $r->numero,
                'nom'       => $r->nom !== '' ? $r->nom : $r->numero,
                'guichet'   => $r->guichet,
                'priorite'  => false,
                'called_at' => \Illuminate\Support\Carbon::parse($r->called_at)->toIso8601String(),
            ], $rows),
        ]);
    }
}
