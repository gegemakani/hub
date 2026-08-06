<?php

namespace App\Http\Controllers;

use App\Events\TicketCalled;
use App\Http\Requests\ValidationRequest;
use App\Http\Resources\ValidationResource;
use App\Models\Dossier;
use App\Models\Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ValidationController extends Controller
{
    /**
     * POST /api/dossiers/{dossier}/valider
     * Valide ou rejette un dossier (superviseur uniquement).
     * La contrainte d'autorisation est portée par ValidationRequest::authorize().
     */
    public function store(ValidationRequest $request, Dossier $dossier): JsonResponse
    {
        DB::beginTransaction();

        try {
            $data = $request->validated();

            // 1. Enregistrer la décision (updateOrCreate pour les dossiers réouverts
            //    qui ont déjà une validation précédente en base)
            $validation = Validation::updateOrCreate(
                ['dossier_id' => $dossier->id],
                [
                    'superviseur_id' => $request->user()->id,
                    'decision' => $data['decision'],
                    'commentaire' => $data['commentaire'] ?? null,
                    'date_validation' => now(),
                ]
            );

            // 2. Mettre à jour le statut du dossier
            $dossier->update([
                'statut' => $data['decision'],
                'motif_rejet' => $data['decision'] === 'rejete'
                    ? ($data['commentaire'] ?? null)
                    : null,
            ]);

            DB::commit();

            // 3. Appel écran file d'attente (non bloquant — Reverb peut être hors ligne)
            if ($data['decision'] === 'rejete') {
                try {
                    $dossier->loadMissing(['usager', 'guichet', 'agent', 'agent.guichet']);

                    $guichetNumero = $dossier->guichet?->numero
                        ?? $dossier->agent?->guichet?->numero;

                    if ($guichetNumero) {
                        broadcast(new TicketCalled(
                            numero:  $dossier->numero_dossier,
                            nom:     $dossier->usager
                                ? "{$dossier->usager->prenom} {$dossier->usager->nom}"
                                : $dossier->numero_dossier,
                            guichet: (string) $guichetNumero,
                        ));
                    }
                } catch (Throwable $broadcastError) {
                    Log::warning('Broadcast TicketCalled ignoré (Reverb indisponible)', [
                        'dossier' => $dossier->numero_dossier,
                        'error'   => $broadcastError->getMessage(),
                    ]);
                }
            }

            broadcast(new \App\Events\NotificationCreated(
                type: $data['decision'] === 'valide' ? 'dossier_valide' : 'dossier_rejete',
                message: $data['decision'] === 'valide'
                    ? "Nouveau dossier validé : {$dossier->numero_dossier}"
                    : "Nouveau dossier rejeté : {$dossier->numero_dossier}",
                dossier_id: $dossier->id,
                numero_dossier: $dossier->numero_dossier,
                timestamp: now()->toIso8601String(),
            ));

            Log::info('Dossier traité', [
                'numero' => $dossier->numero_dossier,
                'decision' => $data['decision'],
                'superviseur' => $request->user()->id,
            ]);

            $validation->load('superviseur');

            $message = $data['decision'] === 'valide'
                ? "Dossier {$dossier->numero_dossier} validé avec succès."
                : "Dossier {$dossier->numero_dossier} rejeté.";

            return response()->json([
                'message' => $message,
                'data' => new ValidationResource($validation),
            ], 201);

        } catch (Throwable $e) {
            DB::rollBack();

            Log::error('Échec validation dossier', [
                'dossier_id' => $dossier->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Une erreur est survenue lors du traitement du dossier.',
                'debug' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}
