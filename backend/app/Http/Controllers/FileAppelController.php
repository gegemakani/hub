<?php

namespace App\Http\Controllers;

use App\Http\Resources\DossierResource;
use App\Models\Dossier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FileAppelController extends Controller
{
    /**
     * GET /api/file-appel
     *
     * File d'appel persistante : tous les dossiers VALIDÉS n'ayant fait l'objet
     * d'AUCUNE remise (provisoire ou définitive), quelle que soit leur date.
     * Toute remise retire le dossier de la file.
     * Calculée à partir de la base : survit aux rechargements, déconnexions
     * et changements de date.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search'   => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page'     => ['nullable', 'integer', 'min:1'],
        ]);

        $user = $request->user();

        $query = Dossier::query()
            ->with(['usager', 'guichet', 'dernierAppel'])
            ->withCount('appels')
            ->where('statut', 'valide')
            ->whereDoesntHave('remises');

        // Le guichetier ne voit que ses propres dossiers (règle V1 inchangée)
        if ($user->isGuichetier()) {
            $query->parAgent($user->id);
        }

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        $query->orderBy('date_soumission')->orderBy('id');

        return DossierResource::collection(
            $query->paginate(min((int) $request->get('per_page', 50), 100))->withQueryString()
        );
    }
}
