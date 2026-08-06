<?php

namespace Database\Factories;

use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<Utilisateur>
 */
class UtilisateurFactory extends Factory
{
    protected $model = Utilisateur::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'nom'            => mb_strtoupper($this->faker->lastName()),
            'prenom'         => $this->faker->firstName(),
            'email'          => $this->faker->unique()->safeEmail(),
            'password'       => self::$password ??= Hash::make('password'),
            'role'           => 'agent_guichet',
            'actif'          => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function superviseur(): static
    {
        return $this->state(['role' => 'superviseur']);
    }

    public function inactif(): static
    {
        return $this->state(['actif' => false]);
    }
}
