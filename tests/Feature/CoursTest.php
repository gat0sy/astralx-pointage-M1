<?php

namespace Tests\Feature;

use App\Models\Affectation;
use App\Models\Cours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class CoursTest extends TestCase
{
    use MakesGraphQLRequests, RefreshDatabase;

    public function test_creation_puis_lecture_par_id(): void
    {
        $id = $this->graphQL('mutation {
            createCours(input: { code: "ALGO1", intitule: "Algorithmique" }) { id }
        }')->assertGraphQLErrorFree()->json('data.createCours.id');

        $this->graphQL('query ($id: ID!) { coursById(id: $id) { code intitule } }', ['id' => $id])
            ->assertExactJson(['data' => ['coursById' => ['code' => 'ALGO1', 'intitule' => 'Algorithmique']]]);
    }

    public function test_code_deja_utilise_par_un_cours_actif_est_refuse(): void
    {
        Cours::factory()->create(['code' => 'ALGO1']);

        $this->graphQL('mutation { createCours(input: { code: "ALGO1", intitule: "Autre" }) { id } }')
            ->assertGraphQLValidationKeys(['input.code']);
    }

    public function test_code_d_un_cours_supprime_est_reutilisable(): void
    {
        Cours::factory()->create(['code' => 'ALGO1'])->delete();

        $this->graphQL('mutation { createCours(input: { code: "ALGO1", intitule: "Algorithmique" }) { id } }')
            ->assertGraphQLErrorFree();

        $this->assertSame(2, Cours::withTrashed()->count());
    }

    public function test_suppression_soft_puis_restauration(): void
    {
        $cours = Cours::factory()->create();

        $this->graphQL('mutation ($id: ID!) { deleteCours(id: $id) { id } }', ['id' => $cours->id]);
        $this->assertSoftDeleted($cours);
        $this->graphQL('{ cours { id } }')->assertJsonCount(0, 'data.cours');
        $this->graphQL('{ cours(trashed: WITH) { id } }')->assertJsonCount(1, 'data.cours');

        $this->graphQL('mutation ($id: ID!) { restoreCours(id: $id) { id } }', ['id' => $cours->id]);
        $this->assertNotSoftDeleted($cours);
    }

    public function test_supprimer_un_cours_avec_une_affectation_active_est_refuse(): void
    {
        $affectation = Affectation::factory()->create(); // crée aussi son cours via CoursFactory

        $this->graphQL('mutation ($id: ID!) { deleteCours(id: $id) { id } }', ['id' => $affectation->cours_id])
            ->assertGraphQLErrorMessage('Impossible de supprimer ce cours : il a encore des affectations actives.');
        $this->assertNotSoftDeleted($affectation->cours);

        // Une fois l'affectation supprimée, le cours peut l'être.
        $affectation->delete();
        $this->graphQL('mutation ($id: ID!) { deleteCours(id: $id) { id } }', ['id' => $affectation->cours_id])
            ->assertGraphQLErrorFree();
        $this->assertSoftDeleted($affectation->cours);
    }

    public function test_une_affectation_expose_son_cours(): void
    {
        $affectation = Affectation::factory()->create();

        $this->graphQL('query ($id: ID!) { affectation(id: $id) { cours { id code } } }', ['id' => $affectation->id])
            ->assertJsonPath('data.affectation.cours.id', (string) $affectation->cours_id)
            ->assertJsonPath('data.affectation.cours.code', $affectation->cours->code);
    }
}
