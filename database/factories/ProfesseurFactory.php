<?php

namespace Database\Factories;

use App\Models\Professeur;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Professeur>
 */
class ProfesseurFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nom' => fake()->lastName(),
            'prenom' => fake()->firstName(),
            'email' => fake()->unique()->safeEmail(),
            'telephone' => fake()->numerify('77 ### ## ##'),
            'specialite' => fake()->randomElement(['Mathématiques', 'Informatique', 'Physique', 'Anglais']),
            'taux_horaire' => fake()->randomElement([5000, 7500, 10000]),
        ];
    }
}
