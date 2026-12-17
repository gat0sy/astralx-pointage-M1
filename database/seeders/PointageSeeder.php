<?php

namespace Database\Seeders;

use App\Models\Affectation;
use App\Models\Pointage;
use Carbon\CarbonPeriod;
use Illuminate\Database\Seeder;

class PointageSeeder extends Seeder
{
    public function run(): void
    {
        $novembre = CarbonPeriod::create('2026-11-01', '2026-11-30');

        foreach (Affectation::all() as $affectation) {
            foreach ($novembre as $jour) {
                // Seulement les jours où le cours a lieu
                if ($jour->dayOfWeekIso !== $affectation->jour_semaine) {
                    continue;
                }

                // Environ 1 séance sur 10 sans pointage (professeur absent)
                if (fake()->boolean(10)) {
                    continue;
                }

                $debut = $jour->copy()->setTimeFromTimeString($affectation->heure_debut);

                Pointage::create([
                    'affectation_id' => $affectation->id,
                    'date_cours' => $jour->toDateString(),
                    'pointe_at' => $debut->copy()->subMinutes(fake()->numberBetween(0, 25)),
                    'statut' => 'ACCEPTE',
                ]);
            }
        }

        // Un refus visible pour la démo : pointage 45 minutes après le début du cours
        $premiere = Affectation::first();

        foreach ($novembre as $jour) {
            if ($jour->dayOfWeekIso !== $premiere->jour_semaine) {
                continue;
            }

            $debut = $jour->copy()->setTimeFromTimeString($premiere->heure_debut);

            Pointage::create([
                'affectation_id' => $premiere->id,
                'date_cours' => $jour->toDateString(),
                'pointe_at' => $debut->copy()->addMinutes(45),
                'statut' => 'REFUSE',
                'motif_refus' => 'Hors plage : pointage possible de '
                    . $debut->copy()->subMinutes(30)->format('H:i') . ' à '
                    . $debut->copy()->addMinutes(30)->format('H:i') . '.',
            ]);

            break; // un seul refus suffit
        }
    }
}