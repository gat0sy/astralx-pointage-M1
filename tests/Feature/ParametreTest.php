<?php

namespace Tests\Feature;

use App\Models\Parametre;
use Database\Seeders\ParametreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class ParametreTest extends TestCase
{
    use MakesGraphQLRequests, RefreshDatabase;

    public function test_valeur_renvoie_la_valeur_d_une_cle_existante(): void
    {
        $this->seed(ParametreSeeder::class);

        $this->assertSame(30, (int) Parametre::valeur('tolerance_minutes', 99));
    }

    public function test_valeur_renvoie_le_defaut_si_la_cle_est_absente(): void
    {
        $this->assertSame(30, Parametre::valeur('cle_absente', 30));
        $this->assertNull(Parametre::valeur('cle_absente'));
    }

    public function test_le_seeder_peut_etre_relance_sans_doublon(): void
    {
        $this->seed(ParametreSeeder::class);
        $this->seed(ParametreSeeder::class);

        $this->assertSame(2, Parametre::count());
    }

    public function test_update_parametre_modifie_la_valeur(): void
    {
        $this->seed(ParametreSeeder::class);
        $id = Parametre::where('cle', 'tolerance_minutes')->value('id');

        $this->graphQL('mutation ($id: ID!) { updateParametre(id: $id, valeur: "15") { valeur } }', ['id' => $id])
            ->assertExactJson(['data' => ['updateParametre' => ['valeur' => '15']]]);

        $this->assertSame(15, (int) Parametre::valeur('tolerance_minutes', 30));
    }
}
