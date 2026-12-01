<?php

namespace App\Http\Controllers;

use App\Models\Dossier;
use App\Services\DoublonPermisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DoublonController extends Controller
{
    public function __construct(private readonly DoublonPermisService $service) {}

    /**
     * GET /api/dossiers/{dossier}/doublons
     * Liste les dossiers existants (y compris archivés) dont une catégorie de permis
     * concorde sur numéro + catégorie + département.
     */
    public function show(Request $request, Dossier $dossier): JsonResponse
    {
        if (! $request->user()->peutValider()) {
            return response()->json(['message' => 'Accès non autorisé.'], 403);
        }

        $doublons = $this->service->pourDossier($dossier);

        return response()->json([
            'data'  => $doublons,
            'total' => count($doublons),
            'dossiers_distincts' => count(array_unique(array_column($doublons, 'dossier_id'))),
        ]);
    }
}
