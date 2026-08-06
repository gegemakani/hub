<?php

namespace Database\Seeders;

use App\Models\CarteGrise;
use App\Models\Dossier;
use App\Models\Guichet;
use App\Models\Permis;
use App\Models\PermisCategorie;
use App\Models\Usager;
use App\Models\Utilisateur;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder de démonstration — génère 20 dossiers variés.
 * Appeler via : php artisan db:seed --class=DossierSeeder
 */
class DossierSeeder extends Seeder
{
    public function run(): void
    {
        $agents    = Utilisateur::where('role', 'agent_guichet')->pluck('id');
        $guichets  = Guichet::actif()->pluck('id');

        if ($agents->isEmpty() || $guichets->isEmpty()) {
            $this->command->error('Lancez d\'abord UtilisateurSeeder et GuichetSeeder.');
            return;
        }

        // Créer 15 usagers de démo
        $usagers = Usager::factory(15)->create();

        $this->command->info('Création de 20 dossiers de démonstration...');

        // 5 × permis nouveau
        foreach ($usagers->take(5) as $usager) {
            $dossier = Dossier::create([
                'usager_id'    => $usager->id,
                'guichet_id'   => $guichets->random(),
                'agent_id'     => $agents->random(),
                'type_service' => 'permis_nouveau',
                'statut'       => 'en_attente',
            ]);
            $this->attachPermis($dossier->id, ['B', 'A1']);
        }

        // 5 × permis duplicata
        foreach ($usagers->slice(5, 5) as $usager) {
            $dossier = Dossier::create([
                'usager_id'    => $usager->id,
                'guichet_id'   => $guichets->random(),
                'agent_id'     => $agents->random(),
                'type_service' => 'permis_duplicata',
                'statut'       => 'en_attente',
            ]);
            $this->attachPermis($dossier->id, ['B'], 'PERM-2019-1234', 'Perte du document');
        }

        // 5 × carte grise duplicata
        foreach ($usagers->slice(10, 5) as $usager) {
            $dossier = Dossier::create([
                'usager_id'    => $usager->id,
                'guichet_id'   => $guichets->random(),
                'agent_id'     => $agents->random(),
                'type_service' => 'carte_grise_duplicata',
                'statut'       => 'en_attente',
            ]);
            CarteGrise::create([
                'dossier_id'             => $dossier->id,
                'immatriculation'        => 'BZV-' . rand(100, 999) . '-A',
                'marque_vehicule'        => fake()->randomElement(['Toyota', 'Peugeot', 'Renault', 'Mitsubishi']),
                'modele_vehicule'        => fake()->randomElement(['Corolla', '206', 'Clio', 'Pajero']),
                'annee_vehicule'         => rand(2005, 2023),
                'numero_chassis'         => strtoupper(fake()->bothify('??#?##?#?##??####')),
                'couleur'                => fake()->randomElement(['Blanc', 'Noir', 'Gris', 'Bleu']),
                'usage'                  => 'Particulier',
                'ancienne_immatriculation' => 'BZV-' . rand(100, 999) . '-B',
                'motif_duplicata'        => 'Détérioration de la carte originale',
            ]);
        }

        // 5 × carte grise nouvelle (redirection — pas de sous-document)
        foreach (Usager::factory(5)->create() as $usager) {
            Dossier::create([
                'usager_id'    => $usager->id,
                'guichet_id'   => $guichets->random(),
                'agent_id'     => $agents->random(),
                'type_service' => 'carte_grise_nouvelle',
                'statut'       => 'en_attente',
            ]);
        }

        $this->command->info('✓ 20 dossiers de démonstration créés.');
    }

    private function attachPermis(
        int $dossierId,
        array $categories,
        ?string $ancienNumero = null,
        ?string $motif = null,
    ): void {
        $permis = Permis::create([
            'dossier_id'          => $dossierId,
            'ancien_numero_permis' => $ancienNumero,
            'motif_duplicata'     => $motif,
        ]);

        foreach ($categories as $cat) {
            PermisCategorie::create([
                'permis_id'     => $permis->id,
                'categorie'     => $cat,
                'numero_permis' => strtoupper(fake()->bothify('??-####-??')),
                'date_obtention'=> fake()->dateTimeBetween('-15 years', '-1 year')->format('Y-m-d'),
                'departement'   => fake()->randomElement([
                    'Brazzaville', 'Pointe-Noire', 'Bouenza', 'Pool', 'Niari',
                ]),
            ]);
        }
    }
}
