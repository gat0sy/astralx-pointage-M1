<?php

namespace Tests\Feature;

use App\Models\Parametre;
use Database\Seeders\ParametreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_le_seeder_peut_etre_relance_sans_doublon_ni_ecraser_une_valeur_modifiee(): void
    {
        $this->seed(ParametreSeeder::class);
        Parametre::where('cle', 'taux_horaire_defaut')->first()->update(['valeur' => '6000']);

        $this->seed(ParametreSeeder::class);

        $this->assertSame(2, Parametre::count());
        $this->assertSame('6000', Parametre::valeur('taux_horaire_defaut'));
    }

    public function test_update_parametre_modifie_la_valeur(): void
    {
        $this->seed(ParametreSeeder::class);
        $id = Parametre::where('cle', 'tolerance_minutes')->value('id');

        $this->graphQL('mutation ($id: ID!) { updateParametre(id: $id, valeur: "15") { valeur } }', ['id' => $id])
            ->assertExactJson(['data' => ['updateParametre' => ['valeur' => '15']]]);

        $this->assertSame(15, (int) Parametre::valeur('tolerance_minutes', 30));
    }

    public function test_update_parametre_refuse_une_tolerance_non_entiere(): void
    {
        $this->seed(ParametreSeeder::class);
        $id = Parametre::where('cle', 'tolerance_minutes')->value('id');

        $this->graphQL('mutation ($id: ID!) { updateParametre(id: $id, valeur: "abc") { valeur } }', ['id' => $id])
            ->assertGraphQLErrorMessage('La tolérance doit être un nombre entier de minutes, positif ou nul.');

        $this->assertSame('30', Parametre::valeur('tolerance_minutes'));
    }

    #[DataProvider('valeursInvalides')]
    public function test_les_valeurs_non_entieres_ou_negatives_sont_refusees(string $cle, string $valeur): void
    {
        $this->seed(ParametreSeeder::class);

        try {
            Parametre::where('cle', $cle)->first()->update(['valeur' => $valeur]);
            $this->fail("« $valeur » aurait dû être refusé pour $cle");
        } catch (\GraphQL\Error\Error) {
            $this->assertNotSame($valeur, Parametre::valeur($cle));
        }
    }

    public static function valeursInvalides(): array
    {
        return [
            'tolérance négative' => ['tolerance_minutes', '-5'],
            'tolérance décimale' => ['tolerance_minutes', '12.5'],
            'tolérance avec espace' => ['tolerance_minutes', ' 30'],
            'taux texte' => ['taux_horaire_defaut', 'abc'],
            'taux négatif' => ['taux_horaire_defaut', '-1'],
        ];
    }

    public function test_zero_est_accepte_et_les_autres_cles_ne_sont_pas_controlees(): void
    {
        $this->seed(ParametreSeeder::class);

        Parametre::where('cle', 'tolerance_minutes')->first()->update(['valeur' => '0']);
        Parametre::create(['cle' => 'nom_etablissement', 'valeur' => 'ISI Dakar']);

        $this->assertSame('0', Parametre::valeur('tolerance_minutes'));
        $this->assertSame('ISI Dakar', Parametre::valeur('nom_etablissement'));
    }
}
