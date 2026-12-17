<?php

namespace Database\Seeders;

use App\Models\Classe;
use App\Models\Cours;
use App\Models\Professeur;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(ParametreSeeder::class);

        Professeur::factory(5)->create();
        Cours::factory(6)->create();
        Classe::factory(3)->create();

                $this->call(AffectationSeeder::class);  
                        $this->call(PointageSeeder::class);
    }
}
