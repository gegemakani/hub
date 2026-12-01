<?php

namespace App\Http\Controllers;

use App\Events\TicketRemoved;
use App\Http\Requests\RemiseRequest;
use App\Http\Resources\RemiseResource;
use App\Models\Dossier;
use App\Models\Remise;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class RemiseController extends Controller
{
    /**
     * POST /api/dossiers/{dossier}/remise
     * Enregistre la remise d'un document à l'usager.
     * Les règles métier (dossier validé, pas de remise existante)
     * sont portées par RemiseRequest::withValidator().
     */
    public function store(RemiseRequest $request, Dossier $dossier): JsonResponse
    {
        $data = $request->validated();

        $remise = Remise::create([
            'dossier_id'          => $dossier->id,
            'type_remise'         => $data['type_remise'],
            'agent_id'            => $request->user()->id,
            'reference_document'  => $data['reference_document'] ?? null,
            'observations'        => $data['observations'] ?? null,
            'nom_recepteur'       => $data['nom_recepteur'] ?? null,
            'telephone_recepteur' => $data['telephone_recepteur'] ?? null,
        ]);

        $remise->load('agent');

        Log::info('Remise enregistrée', [
            'numero_dossier' => $dossier->numero_dossier,
            'type_remise' => $data['type_remise'],
            'agent_id' => $request->user()->id,
        ]);

        // V1.1 : TOUTE remise (provisoire ou définitive) retire le dossier de la file
        // d'attente des usagers. La file étant calculée depuis la base, aucun cache
        // n'est à mettre à jour ; l'événement rafraîchit immédiatement les écrans connectés
        // (les écrans hors ligne se resynchronisent au prochain rafraîchissement).
        try {
            broadcast(new TicketRemoved(
                numero: $dossier->numero_dossier,
                removedAt: now()->toIso8601String(),
            ));
        } catch (Throwable $broadcastError) {
            Log::warning('Broadcast TicketRemoved ignoré (Reverb indisponible)', [
                'dossier' => $dossier->numero_dossier,
                'error' => $broadcastError->getMessage(),
            ]);
        }

        return response()->json([
            'message' => "Remise ({$data['type_remise']}) enregistrée pour le dossier {$dossier->numero_dossier}.",
            'data' => new RemiseResource($remise),
        ], 201);
    }
}
