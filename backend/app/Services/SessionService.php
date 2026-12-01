<?php

namespace App\Services;

use App\Models\Utilisateur;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Révocation des sessions et jetons d'un utilisateur.
 *
 * Utilisé pour la règle métier « une seule session active par utilisateur »,
 * à la désactivation d'un compte et au changement de mot de passe ou de rôle.
 */
class SessionService
{
    public function revoquerTout(Utilisateur $utilisateur, ?string $sessionConservee = null): void
    {
        $utilisateur->tokens()->delete();

        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $utilisateur->id)
                ->when($sessionConservee, fn ($q) => $q->where('id', '!=', $sessionConservee))
                ->delete();
        }
    }
}
