<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReouvertureRequest;
use App\Http\Resources\ReouvertureResource;
use App\Models\Dossier;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ReouvertureController extends Controller
{
    /**
     * POST /api/dossiers/{dossier}/reouverture
     * Réouvre un dossier rejeté (superviseur uniquement).
     * Nécessite une raison textuelle et une image de preuve.
     */
    public function store(ReouvertureRequest $request, Dossier $dossier): JsonResponse
    {
        DB::beginTransaction();

        try {
            // Stocker l'image de preuve
            $chemin = $request->file('preuve_image')
                ->store('preuves', 'local'); // V1.2 : stockage PRIVÉ

            // Créer l'entrée de réouverture
            $reouverture = $dossier->reouvertures()->create([
                'superviseur_id'   => $request->user()->id,
                'raison'           => $request->validated('raison'),
                'preuve_image'     => $chemin,
                'preuve_disque'    => 'local',
                'date_reouverture' => now(),
            ]);

            // Remettre le dossier en attente
            $dossier->update(['statut' => 'en_attente']);

            DB::commit();

            $reouverture->load('superviseur');

            Log::info('Dossier réouvert', [
                'dossier_id'    => $dossier->id,
                'numero'        => $dossier->numero_dossier,
                'superviseur'   => $request->user()->id,
            ]);

            return response()->json([
                'message'     => "Le dossier {$dossier->numero_dossier} a été réouvert avec succès.",
                'reouverture' => new ReouvertureResource($reouverture),
            ], 201);

        } catch (Throwable $e) {
            DB::rollBack();

            // Nettoyer le fichier uploadé en cas d'erreur
            if (isset($chemin)) {
                Storage::disk('local')->delete($chemin);
            }

            Log::error('Échec réouverture dossier', [
                'dossier_id' => $dossier->id,
                'error'      => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Une erreur est survenue lors de la réouverture du dossier.',
                'debug'   => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}
