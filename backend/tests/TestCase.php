<?php

namespace Tests;

use App\Models\Dossier;
use App\Models\Guichet;
use App\Models\Permis;
use App\Models\PermisCategorie;
use App\Models\Usager;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    // Transactions annulées après chaque test — jamais de migrate:fresh / db:wipe.
    use DatabaseTransactions;

    public function createApplication()
    {
        $app = require __DIR__ . '/../bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        // Garde-fou : les tests ne doivent JAMAIS toucher une autre base.
        $base = (string) $app['config']->get('database.connections.pgsql.database');
        if (! str_ends_with($base, '_testing')) {
            throw new RuntimeException("Tests refusés : la base « {$base} » n'est pas une base de test (_testing).");
        }

        return $app;
    }

    // ── Fabriques de données de test ─────────────────────────────────────────

    protected function guichet(string $numero = 'T01'): Guichet
    {
        return Guichet::firstOrCreate(['numero' => $numero], ['libelle' => "Guichet {$numero}", 'actif' => true]);
    }

    protected function utilisateur(string $role, ?Guichet $guichet = null): Utilisateur
    {
        static $n = 0;
        $n++;

        return Utilisateur::create([
            'nom'        => 'TEST' . strtoupper($role),
            'prenom'     => 'Agent' . $n,
            'email'      => "{$role}{$n}_" . uniqid() . '@test.dgtt',
            'password'   => 'password1',
            'role'       => $role,
            'guichet_id' => ($guichet ?? $this->guichet())->id,
            'actif'      => true,
        ]);
    }

    protected function usager(string $nom = 'MOUKALA'): Usager
    {
        return Usager::create(['nom' => $nom, 'prenom' => 'Jean', 'nationalite' => 'Congolaise']);
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string}>  $categories  [categorie, numero, departement]
     */
    protected function dossierPermis(
        array $categories,
        string $statut = 'en_attente',
        ?Utilisateur $agent = null,
        ?string $dateSoumission = null,
    ): Dossier {
        $agent ??= $this->utilisateur('guichetier');

        $dossier = Dossier::create([
            'usager_id'       => $this->usager()->id,
            'guichet_id'      => $agent->guichet_id,
            'agent_id'        => $agent->id,
            'type_service'    => 'permis_nouveau',
            'statut'          => $statut,
            'date_soumission' => $dateSoumission ?? now(),
        ]);

        $permis = Permis::create(['dossier_id' => $dossier->id]);
        foreach ($categories as [$cat, $num, $dep]) {
            PermisCategorie::create([
                'permis_id'      => $permis->id,
                'categorie'      => $cat,
                'numero_permis'  => $num,
                'date_obtention' => '2020-01-01',
                'departement'    => $dep,
            ]);
        }

        return $dossier->fresh();
    }
}
