<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            GuichetSeeder::class,
            UtilisateurSeeder::class,
            // DossierSeeder::class,  // décommenter pour des données de démo
        ]);

        $this->command->info('✓ Base initialisée avec succès.');
        $this->command->table(
            ['Rôle', 'Email', 'Mot de passe'],
            [
                ['Administrateur', env('ADMIN_EMAIL', 'admin@dgtt.gov'), env('ADMIN_PASSWORD', 'dgtt@2024')],
            ]
        );
    }
}
