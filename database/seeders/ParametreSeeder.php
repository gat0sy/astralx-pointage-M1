<?php

namespace Database\Seeders;

use App\Models\Parametre;
use Illuminate\Database\Seeder;

class ParametreSeeder extends Seeder
{
    /**
     * Idempotent : firstOrCreate crée les clés absentes sans écraser
     * une valeur modifiée depuis l'API.
     */
    public function run(): void
    {
        $valeurs = [
            ['cle' => 'tolerance_minutes', 'valeur' => '30', 'description' => 'Minutes acceptées avant et après le début du cours'],
            ['cle' => 'taux_horaire_defaut', 'valeur' => '5000', 'description' => "Taux horaire en FCFA si le professeur n'en a pas"],
        ];

        foreach ($valeurs as $v) {
            Parametre::firstOrCreate(['cle' => $v['cle']], $v);
        }
    }
}
