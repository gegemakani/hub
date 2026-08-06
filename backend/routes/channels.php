<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| queue-display est un canal public : n'importe quel client (écran de salle
| d'attente) peut s'y abonner sans authentification.
|
*/

Broadcast::channel('queue-display', fn () => true);
