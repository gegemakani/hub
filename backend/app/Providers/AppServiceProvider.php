<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // ── Protection de la base de production (V1.1) ────────────────────
        // Interdit en production : migrate:fresh, migrate:refresh, migrate:reset,
        // migrate:rollback et db:wipe. Seul `migrate` (additif) reste autorisé.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // ── Rate limiters ─────────────────────────────────────────────────
        // V1.2 : le temps réel (présence, rafraîchissements) dépasse 60 requêtes/min
        // pour un poste actif ; l'utilisateur authentifié dispose de 600/min, l'anonyme
        // reste à 60/min par IP (connexion, borne et synthèse vocale ont leurs propres limites).
        RateLimiter::for('api', function ($request) {
            return $request->user()
                ? Limit::perMinute(600)->by('utilisateur:' . $request->user()->id)
                : Limit::perMinute(60)->by('ip:' . $request->ip());
        });

        // V1.2 — Borne d'accueil : limite par borne (clé d'appareil), à défaut par IP
        RateLimiter::for('borne', function ($request) {
            $borne = $request->attributes->get('borne');

            return Limit::perMinute((int) config('borne.limite_par_minute', 20))
                ->by($borne ? 'borne:' . $borne->id : 'borne-ip:' . $request->ip());
        });

        // ── Supprimer le wrapper "data" de JsonResource ────────────────────
        // Conservé ici car les controllers l'ajoutent manuellement.
        // JsonResource::withoutWrapping();

        // ── Règle de mot de passe par défaut ──────────────────────────────
        Password::defaults(function () {
            return Password::min(8)
                ->letters()
                ->numbers();
        });

        // ── Log des requêtes SQL en local (debug) ─────────────────────────
        if ($this->app->environment('local') && config('app.debug')) {
            DB::listen(function ($query) {
                if ($query->time > 500) {   // Seulement les requêtes > 500 ms
                    Log::channel('daily')->warning('Requête SQL lente détectée', [
                        'sql'      => $query->sql,
                        'bindings' => $query->bindings,
                        'time_ms'  => $query->time,
                    ]);
                }
            });
        }
    }
}
