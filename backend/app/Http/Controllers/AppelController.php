<?php

namespace App\Http\Controllers;

use App\Events\TicketCalled;
use App\Models\Appel;
use App\Models\Dossier;
use App\Models\Guichet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class AppelController extends Controller
{
    /**
     * POST /api/dossiers/{dossier}/appeler
     * Convoque un usager au guichet sur l'écran d'affichage.
     *
     * V1.1 : l'appel est PERSISTÉ en base (table appels) avant diffusion.
     * Le dossier reste dans la file tant qu'aucune remise (provisoire ou définitive) n'est faite.
     */
    public function store(Request $request, Dossier $dossier): JsonResponse
    {
        $user = $request->user();

        $request->validate([
            'guichet_id' => ['sometimes', 'nullable', 'integer', 'exists:guichets,id'],
        ]);

        if ($dossier->statut !== 'valide') {
            return response()->json(['message' => 'Seuls les dossiers validés peuvent être appelés.'], 422);
        }

        // Toute remise (provisoire ou définitive) sort le dossier de la file d'attente
        if ($dossier->remises()->exists()) {
            return response()->json(['message' => 'Une remise a déjà été enregistrée pour ce dossier : il ne figure plus dans la file d\'attente.'], 422);
        }

        // Le guichetier ne peut appeler que ses propres dossiers (cohérent avec la file)
        if ($user->isGuichetier() && $dossier->agent_id !== $user->id) {
            return response()->json(['message' => 'Accès non autorisé.'], 403);
        }

        // Superviseur / administrateur sans guichet assigné : guichet choisi explicitement
        $guichet = $user->guichet;
        if ($request->filled('guichet_id') && ($user->peutChoisirGuichet() || ! $guichet)) {
            $guichet = Guichet::find($request->guichet_id);
        }

        $guichetLibelle = $guichet?->libelle ?? $guichet?->numero;

        if (! $guichetLibelle) {
            return response()->json(['message' => 'Aucun guichet assigné à votre compte. Sélectionnez un guichet.'], 422);
        }

        $dossier->loadMissing('usager');

        $nomUsager = $dossier->usager
            ? trim("{$dossier->usager->prenom} {$dossier->usager->nom}")
            : $dossier->numero_dossier;

        $appel = Appel::create([
            'dossier_id'     => $dossier->id,
            'utilisateur_id' => $user->id,
            'guichet'        => (string) $guichetLibelle,
            'origine'        => Appel::ORIGINE_APPEL,
            'called_at'      => now(),
        ]);

        $tempsReel = true;
        try {
            broadcast(new TicketCalled(
                numero:   $dossier->numero_dossier,
                nom:      $nomUsager,
                guichet:  (string) $guichetLibelle,
                calledAt: $appel->called_at->toIso8601String(),
            ));
        } catch (Throwable $e) {
            $tempsReel = false;
            Log::warning('Broadcast AppelController ignoré (Reverb indisponible)', [
                'dossier' => $dossier->numero_dossier,
                'error'   => $e->getMessage(),
            ]);
        }

        return response()->json([
            'message' => $tempsReel
                ? "Usager {$dossier->numero_dossier} appelé au ".Guichet::libellePublic($guichet?->numero ?? $guichetLibelle).'.'
                : "Appel enregistré pour {$dossier->numero_dossier}. Service temps réel indisponible : l'écran l'affichera sous quelques secondes.",
            'temps_reel' => $tempsReel,
            'appel' => [
                'id'        => $appel->id,
                'guichet'   => $appel->guichet,
                'called_at' => $appel->called_at->toIso8601String(),
            ],
        ]);
    }
}
