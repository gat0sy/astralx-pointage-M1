<?php

namespace Database\Factories;

use App\Models\Affectation;
use App\Models\Classe;
use App\Models\Cours;
use App\Models\Professeur;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Affectation>
 */
class AffectationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $debut = fake()->randomElement(['08:00', '10:00', '14:00', '16:00']);

        return [
            'professeur_id' => Professeur::factory(),
            'cours_id' => Cours::factory(),
            'classe_id' => Classe::factory(),
            'jour_semaine' => fake()->numberBetween(1, 6), // ISO : 1 = lundi … 7 = dimanche
            'heure_debut' => $debut,
            'heure_fin' => Carbon::createFromFormat('H:i', $debut)->addHours(2)->format('H:i'),
            'date_debut' => '2026-10-01',
            'date_fin' => '2027-06-30',
        ];
    }
}
