<?php

namespace Database\Seeders;

use App\Models\Parametre;
use Illuminate\Database\Seeder;

class ParametreSeeder extends Seeder
{
    /**
     * Idempotent : updateOrCreate permet de relancer le seeder sans doublon.
     */
    public function run(): void
    {
        $valeurs = [
            ['cle' => 'tolerance_minutes', 'valeur' => '30', 'description' => 'Minutes acceptées avant et après le début du cours'],
            ['cle' => 'taux_horaire_defaut', 'valeur' => '5000', 'description' => "Taux horaire en FCFA si le professeur n'en a pas"],
        ];

        foreach ($valeurs as $v) {
            Parametre::updateOrCreate(['cle' => $v['cle']], $v);
        }
    }
}
