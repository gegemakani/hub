<?php

use App\Http\Middleware\CheckRole;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web:      __DIR__ . '/../routes/web.php',
        api:      __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health:   '/up',
    )
    // V1.2 : authentification des canaux privés sous /api (seul préfixe routé
    // vers Laravel par la passerelle), avec la session Sanctum de l'agent.
    ->withBroadcasting(
        __DIR__ . '/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum', 'compte.actif']],
    )
    ->withMiddleware(function (Middleware $middleware) {

        // V1.2 — Sanctum en mode SPA : les requêtes du frontend (même origine,
        // listée dans SANCTUM_STATEFUL_DOMAINS) sont authentifiées par cookie de
        // session HttpOnly + protection CSRF. Les autres clients restent en Bearer.
        $middleware->group('api', [
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            // V1.2 : limiteur nommé « api » (600/min par agent authentifié, 60/min par IP sinon)
            'throttle:api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);

        // V1.2 — Passerelle HTTPS : en-têtes X-Forwarded-* acceptés uniquement
        // depuis les réseaux internes (Docker / réseau local du serveur)
        $proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '')))));
        if ($proxies !== []) {
            $middleware->trustProxies(at: $proxies);
        }

        // V1.2 — Noms d'hôte acceptés (protection contre l'usurpation de l'en-tête Host)
        $hotes = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_HOSTS', '')))));
        if ($hotes !== []) {
            $hotes[] = 'nginx'; // appels internes du conteneur frontend
            $middleware->trustHosts(at: array_map(fn ($h) => '^' . preg_quote($h, '/') . '$', $hotes), subdomains: false);
        }

        // Alias de middleware disponibles dans les routes
        $middleware->alias([
            'role'        => CheckRole::class,
            'audit.admin' => \App\Http\Middleware\JournaliserActionsAdministrateur::class,
            'borne'       => \App\Http\Middleware\VerifierBorne::class,
            'compte.actif' => \App\Http\Middleware\VerifierCompteActif::class,
        ]);

        // Force les réponses JSON pour toutes les requêtes API
        $middleware->api(append: [
            \Illuminate\Http\Middleware\SetCacheHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {

        // ── Toujours répondre en JSON pour les routes /api/* ───────────────

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        // ── 401 Unauthenticated ────────────────────────────────────────────
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Non authentifié. Veuillez vous connecter.',
                ], 401);
            }
        });

        // ── 404 Not Found ──────────────────────────────────────────────────
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Ressource introuvable.',
                ], 404);
            }
        });

        // ── 422 Validation ────────────────────────────────────────────────
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Les données envoyées sont invalides.',
                    'errors'  => $e->errors(),
                ], 422);
            }
        });

        // ── HTTP génériques (403, 422, etc.) ──────────────────────────────
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => $e->getMessage() ?: 'Erreur HTTP ' . $e->getStatusCode(),
                ], $e->getStatusCode());
            }
        });
    })
    ->create();
