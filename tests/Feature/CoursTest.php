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

    public function test_longueurs_alignees_sur_les_classes(): void
    {
        $code21 = str_repeat('A', 21);
        $intitule151 = str_repeat('a', 151);

        $this->graphQL("mutation { createCours(input: { code: \"{$code21}\", intitule: \"Algorithmique\" }) { id } }")
            ->assertGraphQLValidationKeys(['input.code']);
        $this->graphQL("mutation { createCours(input: { code: \"ALGO1\", intitule: \"{$intitule151}\" }) { id } }")
            ->assertGraphQLValidationKeys(['input.intitule']);

        $this->graphQL('mutation { createCours(input: { code: "' . str_repeat('A', 20) . '", intitule: "' . str_repeat('a', 150) . '" }) { id } }')
            ->assertGraphQLErrorFree();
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
            ->assertGraphQLErrorMessage("Impossible de supprimer ce cours : il a encore 1 affectation active, pour 1 professeur. Supprimez-la d'abord.");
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

    public function test_modification_avec_le_code_d_un_autre_cours_actif_est_refusee(): void
    {
        Cours::factory()->create(['code' => 'ALGO1']);
        Cours::factory()->create(['code' => 'ANCIEN'])->delete();
        $cours = Cours::factory()->create(['code' => 'BD1']);

        $modifier = fn (string $code) => $this->graphQL('mutation ($id: ID!, $code: String!) {
            updateCours(id: $id, input: { code: $code }) { code }
        }', ['id' => $cours->id, 'code' => $code]);

        $modifier('ALGO1')->assertGraphQLErrorMessage('Ce code est déjà utilisé par un autre cours.');
        $this->assertSame('BD1', $cours->fresh()->code);

        // Son propre code, ou celui d'un cours supprimé, restent acceptés.
        $modifier('BD1')->assertGraphQLErrorFree();
        $modifier('ANCIEN')->assertGraphQLErrorFree();
        $this->assertSame('ANCIEN', $cours->fresh()->code);
    }
}
