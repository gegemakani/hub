<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUtilisateurRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    /**
     * GET /api/admin/utilisateurs
     * Liste tous les utilisateurs (sauf les admins).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Utilisateur::whereNot('role', 'administrateur')
            ->orderBy('nom')->orderBy('prenom');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nom', 'ilike', "%{$search}%")
                    ->orWhere('prenom', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        return UtilisateurResource::collection(
            $query->paginate(20)->withQueryString()
        );
    }

    /**
     * POST /api/admin/utilisateurs
     * Crée un nouveau compte utilisateur.
     */
    public function store(StoreUtilisateurRequest $request): JsonResponse
    {
        $data = $request->validated();

        $utilisateur = Utilisateur::create([
            'nom' => $data['nom'],
            'prenom' => $data['prenom'] ?? null,
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $data['role'],
            'guichet_id' => $data['guichet_id'] ?? null,
            'actif' => true,
        ]);

        return response()->json([
            'message' => "Compte créé pour {$utilisateur->nom_complet}.",
            'data' => new UtilisateurResource($utilisateur),
        ], 201);
    }

    /**
     * PUT /api/admin/utilisateurs/{utilisateur}
     * Modifie un utilisateur (rôle, actif, mot de passe).
     */
    public function update(Request $request, Utilisateur $utilisateur): JsonResponse
    {
        $data = $request->validate([
            'nom' => ['sometimes', 'string', 'max:100'],
            'prenom' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'email', Rule::unique('utilisateurs')->ignore($utilisateur->id)],
            'password' => ['sometimes', 'string', 'min:8'],
            'role' => ['sometimes', Rule::in(['guichetier', 'validateur', 'superviseur', 'appelant'])],
            'guichet_id' => ['sometimes', 'integer', 'exists:guichets,id,actif,1'],
            'actif' => ['sometimes', 'boolean'],
        ]);

        $utilisateur->update($data);

        // V1.2 : désactivation, changement de rôle ou de mot de passe → sessions révoquées
        if (array_key_exists('password', $data) || array_key_exists('role', $data)
            || (array_key_exists('actif', $data) && ! $data['actif'])) {
            app(\App\Services\SessionService::class)->revoquerTout($utilisateur);
            app(\App\Services\DisponibiliteService::class)->deconnexion($utilisateur, \App\Models\HistoriqueDisponibilite::ADMINISTRATEUR, $request->user(), "Compte modifié par l'administrateur");
        }

        return response()->json([
            'message' => 'Compte mis à jour.',
            'data' => new UtilisateurResource($utilisateur),
        ]);
    }

    /**
     * DELETE /api/admin/utilisateurs/{utilisateur}
     * Désactive un compte (soft delete).
     */
    public function destroy(Utilisateur $utilisateur): JsonResponse
    {
        $utilisateur->update(['actif' => false]);
        $utilisateur->delete();
        app(\App\Services\SessionService::class)->revoquerTout($utilisateur);
        app(\App\Services\DisponibiliteService::class)->deconnexion($utilisateur, \App\Models\HistoriqueDisponibilite::ADMINISTRATEUR, request()->user(), 'Compte désactivé');

        return response()->json([
            'message' => "Compte de {$utilisateur->nom_complet} désactivé.",
        ]);
    }
}
