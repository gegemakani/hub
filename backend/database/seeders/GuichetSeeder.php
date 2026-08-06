<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GuichetSeeder extends Seeder
{
    public function run(): void
    {
        // Évite les doublons — vérifie spécifiquement G01 (CAISSE/BIO insérés par migration)
        if (DB::table('guichets')->where('numero', 'G01')->exists()) {
            $this->command->warn('Guichets G01-G12 déjà présents — ignoré.');
            return;
        }

        $guichets = array_map(
            fn (int $i) => [
                'numero'     => 'G' . str_pad($i, 2, '0', STR_PAD_LEFT),
                'libelle'    => 'Guichet ' . str_pad($i, 2, '0', STR_PAD_LEFT),
                'actif'      => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            range(1, 12)
        );

        DB::table('guichets')->insert($guichets);

        $this->command->info('✓ 12 guichets créés (G01–G12).');
    }
}
