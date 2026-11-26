<?php

namespace App\Console\Commands;

use App\Services\AffectationService;
use App\Services\DisponibiliteService;
use Illuminate\Console\Command;

/**
 * V1.2 — Expiration de la présence technique des agents (connexion perdue
 * sans déconnexion propre) puis relance de l'affectation des demandes en
 * attente. Planifiée chaque minute (routes/console.php, service « scheduler »).
 */
class ExpirerPresences extends Command
{
    protected $signature = 'dgtt:presence:expirer';

    protected $description = 'Passe en DÉCONNECTÉ les agents sans signal de présence et relance les affectations en attente';

    public function handle(DisponibiliteService $disponibilites, AffectationService $affectations): int
    {
        $expirees = $disponibilites->expirerPresences();
        $affectees = $affectations->traiterFileAttente();
        $this->info("Présences expirées : {$expirees} — demandes affectées : {$affectees}");

        return self::SUCCESS;
    }
}
