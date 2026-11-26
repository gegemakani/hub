<?php

namespace App\Http\Controllers;

use App\Http\Resources\GuichetResource;
use App\Models\Guichet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class GuichetController extends Controller
{
    /**
     * GET /api/guichets
     * Liste tous les guichets actifs.
     */
    public function index(): AnonymousResourceCollection
    {
        $guichets = Guichet::actif()->get();

        return GuichetResource::collection($guichets);
    }

    /**
     * GET /api/admin/guichets
     * Tous les guichets (actifs et inactifs) avec leurs compteurs — administrateur.
     */
    public function adminIndex(): JsonResponse
    {
        $guichets = Guichet::query()
            ->withCount([
                'dossiers',
                'dossiers as dossiers_en_attente_count' => fn ($q) => $q->where('statut', 'en_attente'),
            ])
            ->orderBy('numero')
            ->get();

        $agents = \App\Models\Utilisateur::query()
            ->selectRaw('guichet_id, count(*) AS total')
            ->whereNotNull('guichet_id')
            ->groupBy('guichet_id')
            ->pluck('total', 'guichet_id');

        return response()->json([
            'data' => $guichets->map(fn (Guichet $g) => [
                'id'                  => $g->id,
                'numero'              => $g->numero,
                'libelle'             => $g->libelle,
                'type'                => $g->type,      // V1.2 : enrolement | information | autre
                'actif'               => $g->actif,
                'dossiers_count'      => $g->dossiers_count,
                'dossiers_en_attente' => $g->dossiers_en_attente_count,
                'agents_count'        => (int) ($agents[$g->id] ?? 0),
            ]),
        ]);
    }

    /**
     * POST /api/admin/guichets
     */
    public function store(Request $request): JsonResponse
    {
        $request->merge(['numero' => mb_strtoupper(trim((string) $request->numero))]);

        $data = $request->validate([
            'numero'  => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9\-]+$/', 'unique:guichets,numero'],
            'libelle' => ['required', 'string', 'max:100'],
            'type'    => ['sometimes', Rule::in(Guichet::TYPES)],
            'actif'   => ['sometimes', 'boolean'],
        ], $this->messages());

        $guichet = Guichet::create($data + ['actif' => true]);

        return response()->json([
            'message' => "Guichet {$guichet->numero} créé.",
            'data'    => new GuichetResource($guichet),
        ], 201);
    }

    /**
     * PUT /api/admin/guichets/{guichet}
     * Pas de suppression : un guichet est désactivé pour préserver l'historique.
     */
    public function update(Request $request, Guichet $guichet): JsonResponse
    {
        if ($request->has('numero')) {
            $request->merge(['numero' => mb_strtoupper(trim((string) $request->numero))]);
        }

        $data = $request->validate([
            'numero'  => ['sometimes', 'string', 'max:10', 'regex:/^[A-Z0-9\-]+$/', Rule::unique('guichets', 'numero')->ignore($guichet->id)],
            'libelle' => ['sometimes', 'string', 'max:100'],
            'type'    => ['sometimes', Rule::in(Guichet::TYPES)],
            'actif'   => ['sometimes', 'boolean'],
        ], $this->messages());

        $guichet->update($data);

        return response()->json([
            'message' => "Guichet {$guichet->numero} mis à jour.",
            'data'    => new GuichetResource($guichet),
        ]);
    }

    private function messages(): array
    {
        return [
            'numero.required' => 'Le numéro du guichet est obligatoire.',
            'numero.unique'   => 'Ce numéro de guichet existe déjà.',
            'numero.regex'    => 'Le numéro ne doit contenir que des lettres majuscules, chiffres ou tirets.',
            'numero.max'      => 'Le numéro ne doit pas dépasser 10 caractères.',
            'libelle.required' => 'Le libellé est obligatoire.',
        ];
    }
}
