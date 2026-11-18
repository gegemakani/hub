<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * POST /api/auth/login
     * Authentifie un utilisateur et retourne un token Sanctum.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $utilisateur = Utilisateur::actif()
            ->where('email', $request->email)
            ->first();

        if (! $utilisateur || ! Hash::check($request->password, $utilisateur->password)) {
            return response()->json([
                'message' => 'Identifiants incorrects. Vérifiez votre email et mot de passe.',
            ], 401);
        }

        // Révoque les anciens tokens avant d'en créer un nouveau
        $utilisateur->tokens()->delete();

        $token = $utilisateur->createToken(
            name:      'dgtt-hub',
            expiresAt: now()->addDays(7),
        )->plainTextToken;

        $utilisateur->load('guichet');

        if ($utilisateur->isAdministrateur()) {
            JournalAuditService::enregistrer($request, 'auth.login', [], $utilisateur, 'Utilisateur', $utilisateur->id, 200);
        }

        return response()->json([
            'message'      => 'Connexion réussie.',
            'token'        => $token,
            'token_type'   => 'Bearer',
            'expires_in'   => 60 * 60 * 24 * 7, // 7 jours en secondes
            'utilisateur'  => new UtilisateurResource($utilisateur),
        ]);
    }

    /**
     * POST /api/auth/logout
     * Révoque le token courant.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Déconnexion réussie.',
        ]);
    }

    /**
     * GET /api/auth/me
     * Retourne l'utilisateur authentifié.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json(new UtilisateurResource($request->user()->load('guichet')));
    }
}
