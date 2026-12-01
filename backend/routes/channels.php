<?php

use App\Models\Utilisateur;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| queue-display est un canal public : n'importe quel client (écran de salle
| d'attente) peut s'y abonner sans authentification. Il ne porte que les
| noms appelés, déjà publics dans la salle.
|
| V1.2 — canaux PRIVÉS (authentification /api/broadcasting/auth) :
|   supervision      : superviseurs et administrateurs (disponibilités, alertes)
|   guichet.{id}     : agents affectés à ce guichet (demandes préenregistrées)
|
*/

Broadcast::channel('queue-display', fn () => true);

Broadcast::channel('supervision', fn (Utilisateur $u) => $u->isSuperviseur() || $u->isAdministrateur());

Broadcast::channel('guichet.{guichetId}', fn (Utilisateur $u, int $guichetId) =>
    (int) $u->guichet_id === $guichetId || $u->isSuperviseur() || $u->isAdministrateur());
