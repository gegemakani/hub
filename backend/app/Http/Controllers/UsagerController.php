<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUsagerRequest;
use App\Http\Requests\UpdateUsagerRequest;
use App\Http\Resources\UsagerResource;
use App\Models\Usager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UsagerController extends Controller
{
    /**
     * GET /api/usagers
     * Liste paginée avec recherche full-text.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Usager::query()->withCount('dossiers');

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        $perPage = min((int) $request->get('per_page', 15), 100);

        $usagers = $query
            ->orderBy($request->get('sort_by', 'nom'))
            ->paginate($perPage)
            ->withQueryString();

        return UsagerResource::collection($usagers);
    }

    /**
     * POST /api/usagers
     * Crée un nouvel usager.
     */
    public function store(StoreUsagerRequest $request): JsonResponse
    {
        $usager = Usager::create($request->validated());

        return response()->json([
            'message' => 'Usager créé avec succès.',
            'data'    => new UsagerResource($usager),
        ], 201);
    }

    /**
     * GET /api/usagers/{usager}
     * Détail d'un usager avec ses dossiers.
     */
    public function show(Usager $usager): JsonResponse
    {
        $usager->load([
            'dossiers' => fn ($q) => $q->with('guichet')->latest('date_soumission'),
        ]);

        return response()->json([
            'data' => new UsagerResource($usager),
        ]);
    }

    /**
     * PUT/PATCH /api/usagers/{usager}
     * Met à jour les informations d'un usager.
     */
    public function update(UpdateUsagerRequest $request, Usager $usager): JsonResponse
    {
        $usager->update($request->validated());

        return response()->json([
            'message' => 'Usager mis à jour avec succès.',
            'data'    => new UsagerResource($usager->fresh()),
        ]);
    }
}
