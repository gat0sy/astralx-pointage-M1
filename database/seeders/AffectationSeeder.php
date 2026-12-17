<?php

namespace Database\Seeders;

use App\Models\Affectation;
use App\Models\Classe;
use App\Models\Cours;
use App\Models\Professeur;
use Illuminate\Database\Seeder;

class AffectationSeeder extends Seeder
{
    public function run(): void
    {
        $profs = Professeur::all()->values();
        $cours = Cours::all()->values();

        foreach (Classe::all()->values() as $i => $classe) {
            foreach (range(1, 5) as $jour) {
                foreach ([['08:00', '10:00', 0], ['10:00', '12:00', 3]] as [$debut, $fin, $decalage]) {
                    Affectation::create([
                        'professeur_id' => $profs[($i + $jour + $decalage) % $profs->count()]->id,
                        'cours_id' => $cours[($i + $jour) % $cours->count()]->id,
                        'classe_id' => $classe->id,
                        'jour_semaine' => $jour,
                        'heure_debut' => $debut,
                        'heure_fin' => $fin,
                        'date_debut' => '2026-10-01',
                        'date_fin' => '2027-06-30',
                    ]);
                }
            }
        }
    }
}