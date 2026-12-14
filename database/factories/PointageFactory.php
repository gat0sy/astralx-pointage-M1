<?php

namespace Database\Factories;

use App\Models\Pointage;
use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\Affectation;

/**
 * @extends Factory<Pointage>
 */
class PointageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
       return [
    'affectation_id' => Affectation::factory(),
    'date_cours' => '2026-12-01',
    'pointe_at' => '2026-12-01 07:55:00',
    'statut' => 'ACCEPTE',
    'motif_refus' => null,
];
    }
}
