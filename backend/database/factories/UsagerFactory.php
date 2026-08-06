<?php

namespace Database\Factories;

use App\Models\Usager;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Usager>
 */
class UsagerFactory extends Factory
{
    protected $model = Usager::class;

    private static array $villes = [
        'Brazzaville', 'Pointe-Noire', 'Dolisie', 'Nkayi',
        'Impfondo', 'Ouesso', 'Owando', 'Mossendjo',
        'Madingou', 'Kinkala', 'Sibiti', 'Gamboma',
    ];

    private static array $departements = [
        'Brazzaville', 'Pointe-Noire', 'Bouenza', 'Pool',
        'Niari', 'Lékoumou', 'Sangha', 'Likouala',
        'Cuvette', 'Plateaux', 'Kouilou',
    ];

    public function definition(): array
    {
        $sexe    = $this->faker->randomElement(['M', 'F']);
        $nom     = mb_strtoupper($this->faker->lastName());
        $prenom  = $sexe === 'M'
            ? $this->faker->firstNameMale()
            : $this->faker->firstNameFemale();

        return [
            'nom'            => $nom,
            'prenom'         => $prenom,
            'date_naissance' => $this->faker->dateTimeBetween('-70 years', '-18 years')->format('Y-m-d'),
            'lieu_naissance' => $this->faker->randomElement(self::$villes),
            'sexe'           => $sexe,
            'nationalite'    => 'Congolaise',
            'adresse'        => $this->faker->address(),
            'telephone'      => '+242 0' . $this->faker->numerify('#########'),
            'numero_cni'     => $this->faker->unique()->numerify('CNI-######-##'),
        ];
    }

    /**
     * Usager sans CNI renseignée.
     */
    public function sansCni(): static
    {
        return $this->state(['numero_cni' => null]);
    }
}
