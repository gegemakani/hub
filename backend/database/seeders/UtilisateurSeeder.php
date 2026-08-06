<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UtilisateurSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('utilisateurs')->where('role', 'administrateur')->exists()) {
            $this->command->warn('Compte administrateur déjà présent — ignoré.');
            return;
        }

        $email    = env('ADMIN_EMAIL',    'admin@dgtt.gov');
        $password = env('ADMIN_PASSWORD', 'dgtt@2024');

        DB::table('utilisateurs')->insert([
            'nom'        => 'ADMIN',
            'prenom'     => 'Système',
            'email'      => $email,
            'password'   => Hash::make($password),
            'role'       => 'administrateur',
            'actif'      => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->command->info("✓ Compte administrateur créé : {$email}");
    }
}
