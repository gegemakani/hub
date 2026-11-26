<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use App\Services\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Authentification — V1.2.
 *
 * Deux modes, choisis automatiquement :
 *  - NAVIGATEUR (requête issue du frontend, Sanctum « stateful ») : session
 *    stockée en base, cookie HttpOnly + Secure + SameSite=Lax, protection CSRF.
 *    Aucun jeton n'est exposé au JavaScript.
 *  - CLIENT API (scripts, intégrations) : jeton Bearer à durée limitée.
 *
 * Règles communes : session UNIQUE par utilisateur (toute nouvelle connexion
 * révoque les autres sessions et jetons), verrouillage temporaire après échecs
 * répétés, journalisation de chaque connexion, échec, blocage et déconnexion.
 */
class AuthController extends Controller
{
    /** Échecs tolérés par compte et par adresse IP avant blocage temporaire. */
    private const ESSAIS_COMPTE_IP = 5;

    /** Échecs tolérés par compte, toutes adresses IP confondues. */
    private const ESSAIS_COMPTE = 10;

    private const BLOCAGE_SECONDES = 900;

    public function __construct(private readonly SessionService $sessions) {}

    /**
     * POST /api/auth/login
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $email   = mb_strtolower(trim((string) $request->email));
        $cleIp   = 'connexion:' . sha1($email . '|' . $request->ip());
        $cleCpte = 'connexion-compte:' . sha1($email);

        if (RateLimiter::tooManyAttempts($cleIp, self::ESSAIS_COMPTE_IP)
            || RateLimiter::tooManyAttempts($cleCpte, self::ESSAIS_COMPTE)) {
            $attente = max(RateLimiter::availableIn($cleIp), RateLimiter::availableIn($cleCpte));
            JournalAuditService::enregistrer($request, 'auth.blocage', ['email' => $email], statutHttp: 429);

            return response()->json([
                'message' => 'Trop de tentatives de connexion. Réessayez dans ' . (int) ceil($attente / 60) . ' minute(s).',
            ], 429)->header('Retry-After', (string) $attente);
        }

        $utilisateur = Utilisateur::actif()->whereRaw('lower(email) = ?', [$email])->first();

        if (! $utilisateur || ! Hash::check((string) $request->password, $utilisateur->password)) {
            RateLimiter::hit($cleIp, self::BLOCAGE_SECONDES);
            RateLimiter::hit($cleCpte, self::BLOCAGE_SECONDES);
            JournalAuditService::enregistrer($request, 'auth.echec_connexion', ['email' => $email], statutHttp: 401);

            return response()->json([
                'message' => 'Identifiants incorrects. Vérifiez votre email et mot de passe.',
            ], 401);
        }

        RateLimiter::clear($cleIp);
        RateLimiter::clear($cleCpte);
        $utilisateur->load('guichet');

        // ── Mode navigateur : session par cookie HttpOnly ────────────────────
        if ($request->hasSession()) {
            Auth::guard('web')->login($utilisateur);
            $request->session()->regenerate();

            // Session unique : toutes les autres sessions et jetons sont révoqués
            $this->sessions->revoquerTout($utilisateur, sessionConservee: $request->session()->getId());

            JournalAuditService::enregistrer($request, 'auth.connexion', ['mode' => 'session'], $utilisateur, 'Utilisateur', $utilisateur->id, 200);
            // V1.2 : connecté, mais JAMAIS disponible automatiquement
            app(\App\Services\DisponibiliteService::class)->connexion($utilisateur);

            return response()->json([
                'message'     => 'Connexion réussie.',
                'utilisateur' => new UtilisateurResource($utilisateur),
            ]);
        }

        // ── Mode client API : jeton Bearer à durée limitée ───────────────────
        $this->sessions->revoquerTout($utilisateur);

        $duree = (int) config('session.lifetime', 480);
        $token = $utilisateur->createToken(name: 'dgtt-hub', expiresAt: now()->addMinutes($duree))->plainTextToken;

        JournalAuditService::enregistrer($request, 'auth.connexion', ['mode' => 'jeton'], $utilisateur, 'Utilisateur', $utilisateur->id, 200);
        app(\App\Services\DisponibiliteService::class)->connexion($utilisateur);

        return response()->json([
            'message'     => 'Connexion réussie.',
            'token'       => $token,
            'token_type'  => 'Bearer',
            'expires_in'  => $duree * 60,
            'utilisateur' => new UtilisateurResource($utilisateur),
        ]);
    }

    /**
     * POST /api/auth/logout — déconnexion effective (session détruite ou jeton révoqué).
     */
    public function logout(Request $request): JsonResponse
    {
        $utilisateur = $request->user();
        $jeton = $utilisateur?->currentAccessToken();

        if ($jeton instanceof PersonalAccessToken) {
            $jeton->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        JournalAuditService::enregistrer($request, 'auth.deconnexion', [], $utilisateur, 'Utilisateur', $utilisateur?->id, 200);
        if ($utilisateur) {
            app(\App\Services\DisponibiliteService::class)->deconnexion($utilisateur);
        }

        return response()->json(['message' => 'Déconnexion réussie.']);
    }

    /**
     * GET /api/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json(new UtilisateurResource($request->user()->load('guichet')));
    }
}
