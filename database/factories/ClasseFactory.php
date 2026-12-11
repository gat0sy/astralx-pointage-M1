<?php

namespace Database\Factories;

use App\Models\Classe;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Classe>
 */
class ClasseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
                'code' => strtoupper(fake()->unique()->bothify('??#??')),
                'libelle' => fake()->randomElement(['Licence 1', 'Licence 2', 'Licence 3', 'Master 1']) . ' ' . fake()->randomElement(['Génie logiciel', 'Réseaux', 'Data']),
                'niveau' => fake()->randomElement(['L1', 'L2', 'L3', 'M1']),
    ];
    }
}
