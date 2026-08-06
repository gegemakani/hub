<?php

namespace App\Http\Controllers;

use App\Events\TicketCalled;
use App\Models\Dossier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class AppelController extends Controller
{
    private const RECENT_CALLS_CACHE_KEY = 'display_queue_recent_calls_v1';

    /**
     * POST /api/dossiers/{dossier}/appeler
     * Appelé par un agent "appelant" pour convoquer un usager au guichet sur l'écran d'affichage.
     */
    public function store(Request $request, Dossier $dossier): JsonResponse
    {
        $user = $request->user();

        if ($dossier->statut !== 'valide') {
            return response()->json(['message' => 'Seuls les dossiers validés peuvent être appelés.'], 422);
        }

        $guichetLibelle = $user->guichet?->libelle ?? $user->guichet?->numero;

        if (!$guichetLibelle) {
            return response()->json(['message' => 'Aucun guichet assigné à votre compte.'], 422);
        }

        $dossier->loadMissing('usager');

        $nomUsager = $dossier->usager
            ? "{$dossier->usager->prenom} {$dossier->usager->nom}"
            : $dossier->numero_dossier;
        $calledAt = now()->toIso8601String();

        $this->storeRecentCall(
            numero: $dossier->numero_dossier,
            nom: $nomUsager,
            guichet: (string) $guichetLibelle,
            calledAt: $calledAt,
        );

        try {
            broadcast(new TicketCalled(
                numero: $dossier->numero_dossier,
                nom: $nomUsager,
                guichet: $guichetLibelle,
                calledAt: $calledAt,
            ));
        } catch (Throwable $e) {
            Log::warning('Broadcast AppelController ignoré (Reverb indisponible)', [
                'dossier' => $dossier->numero_dossier,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => "Impossible d'afficher l'appel pour {$dossier->numero_dossier}. Service temps réel indisponible.",
            ], 503);
        }

        return response()->json(['message' => "Usager {$dossier->numero_dossier} appelé au guichet {$guichetLibelle}."]);
    }

    /**
     * Conserve un historique court des appels pour fallback polling des écrans.
     */
    private function storeRecentCall(string $numero, string $nom, string $guichet, string $calledAt): void
    {
        $recentCalls = Cache::get(self::RECENT_CALLS_CACHE_KEY, []);
        if (!is_array($recentCalls)) {
            $recentCalls = [];
        }

        $recentCalls[] = [
            'numero' => $numero,
            'nom' => $nom,
            'guichet' => $guichet,
            'priorite' => false,
            'called_at' => $calledAt,
        ];

        $startOfDay = now()->startOfDay()->timestamp;
        $recentCalls = array_values(array_filter($recentCalls, function (array $row) use ($startOfDay): bool {
            $ts = isset($row['called_at']) ? strtotime((string) $row['called_at']) : false;
            return $ts !== false && $ts >= $startOfDay;
        }));

        if (count($recentCalls) > 120) {
            $recentCalls = array_slice($recentCalls, -120);
        }

        Cache::put(self::RECENT_CALLS_CACHE_KEY, $recentCalls, now()->endOfDay());
    }
}
