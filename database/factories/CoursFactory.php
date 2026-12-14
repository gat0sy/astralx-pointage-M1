<?php

namespace Database\Factories;

use App\Models\Cours;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cours>
 */
class CoursFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('???###')),
            'intitule' => fake()->randomElement(['Algorithmique', 'Bases de données', 'Réseaux', 'Anglais technique', 'Génie logiciel', 'Mathématiques discrètes']),
        ];
    }
}
