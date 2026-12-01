<?php

namespace App\Http\Controllers;

use App\Events\NotificationCreated;
use App\Events\TicketCalled;
use App\Http\Requests\ValidationRequest;
use App\Http\Resources\ValidationResource;
use App\Models\Appel;
use App\Models\Dossier;
use App\Models\Validation;
use App\Services\JournalAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ValidationController extends Controller
{
    /**
     * POST /api/dossiers/{dossier}/valider
     * Valide ou rejette un dossier (validateur, superviseur, administrateur).
     * Autorisation et détection des doublons : ValidationRequest.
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

        // ── Actions post-décision : jamais bloquantes ──────────────────────────

        // 3. Traçabilité : validation prononcée malgré un doublon détecté
        if ($data['decision'] === 'valide' && $request->doublonsDetectes !== []) {
            JournalAuditService::enregistrer(
                request: $request,
                action: 'validation_malgre_doublons',
                donnees: [
                    'numero_dossier' => $dossier->numero_dossier,
                    'doublons' => array_map(fn ($d) => [
                        'numero_dossier' => $d['numero_dossier'],
                        'categorie' => $d['categorie'],
                        'numero_permis' => $d['numero_permis_existant'],
                        'departement' => $d['departement_existant'],
                        'statut' => $d['statut'],
                        'archive' => $d['archive'],
                    ], $request->doublonsDetectes),
                ],
                cibleType: 'Dossier',
                cibleId: $dossier->id,
                statutHttp: 201,
            );
        }

        // 4. Convocation à l'écran après rejet (appel persisté)
        if ($data['decision'] === 'rejete') {
            try {
                $dossier->loadMissing(['usager', 'guichet', 'agent', 'agent.guichet']);

                $guichetNumero = $dossier->guichet?->numero
                    ?? $dossier->agent?->guichet?->numero;

                if ($guichetNumero) {
                    $appel = Appel::create([
                        'dossier_id' => $dossier->id,
                        'utilisateur_id' => $request->user()->id,
                        'guichet' => (string) $guichetNumero,
                        'origine' => Appel::ORIGINE_REJET,
                        'called_at' => now(),
                    ]);

                    broadcast(new TicketCalled(
                        numero:   $dossier->numero_dossier,
                        nom:      $dossier->usager
                            ? trim("{$dossier->usager->prenom} {$dossier->usager->nom}")
                            : $dossier->numero_dossier,
                        guichet:  (string) $guichetNumero,
                        calledAt: $appel->called_at->toIso8601String(),
                    ));
                }
            } catch (Throwable $broadcastError) {
                Log::warning('Broadcast TicketCalled ignoré (Reverb indisponible)', [
                    'dossier' => $dossier->numero_dossier,
                    'error'   => $broadcastError->getMessage(),
                ]);
            }
        }

        // 5. Notification temps réel
        try {
            broadcast(new NotificationCreated(
                type: $data['decision'] === 'valide' ? 'dossier_valide' : 'dossier_rejete',
                message: $data['decision'] === 'valide'
                    ? "Nouveau dossier validé : {$dossier->numero_dossier}"
                    : "Nouveau dossier rejeté : {$dossier->numero_dossier}",
                dossier_id: $dossier->id,
                numero_dossier: $dossier->numero_dossier,
                timestamp: now()->toIso8601String(),
            ));
        } catch (Throwable $broadcastError) {
            Log::warning('Broadcast NotificationCreated ignoré (Reverb indisponible)', [
                'dossier' => $dossier->numero_dossier,
                'error'   => $broadcastError->getMessage(),
            ]);
        }

        Log::info('Dossier traité', [
            'numero' => $dossier->numero_dossier,
            'decision' => $data['decision'],
            'superviseur' => $request->user()->id,
            'doublons' => count($request->doublonsDetectes),
        ]);

        $validation->load('superviseur');

        $message = $data['decision'] === 'valide'
            ? "Dossier {$dossier->numero_dossier} validé avec succès."
            : "Dossier {$dossier->numero_dossier} rejeté.";

        return response()->json([
            'message' => $message,
            'data' => new ValidationResource($validation),
            'doublons_confirmes' => $data['decision'] === 'valide' ? count($request->doublonsDetectes) : 0,
        ], 201);
    }
}
