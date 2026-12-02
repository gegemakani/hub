<?php

namespace Tests\Feature;

use App\Models\Guichet;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Libellé public des guichets : « Guichet n°7 » au lieu du code « G07 ».
 */
class GuichetLibelleTest extends TestCase
{
    public static function cas(): array
    {
        return [
            'code'               => ['G01', 'Guichet n°1'],
            'code à deux chiffres' => ['G12', 'Guichet n°12'],
            'libellé historique' => ['Guichet 07', 'Guichet n°7'],
            'idempotent'         => ['Guichet n°7', 'Guichet n°7'],
            'caisse'             => ['CAISSE', 'Caisse'],
            'biométrie'          => ['BIO', 'Biométrie'],
            'biométrie accentuée' => ['Biométrie', 'Biométrie'],
            'vide'               => ['', ''],
            'nul'                => [null, ''],
            'autre'              => ['ACCUEIL', 'ACCUEIL'],
        ];
    }

    #[DataProvider('cas')]
    public function test_libelle_public(?string $entree, string $attendu): void
    {
        $this->assertSame($attendu, Guichet::libellePublic($entree));
    }
}
