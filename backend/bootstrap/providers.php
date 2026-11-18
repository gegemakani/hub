<?php

/*
|--------------------------------------------------------------------------
| Fournisseurs de services de l'application (Laravel 11)
|--------------------------------------------------------------------------
|
| V1.1 : ce fichier était absent, AppServiceProvider n'était donc jamais
| chargé. Il porte désormais l'interdiction des commandes destructrices
| (migrate:fresh, db:wipe, …) en production.
|
*/

return [
    App\Providers\AppServiceProvider::class,
];
