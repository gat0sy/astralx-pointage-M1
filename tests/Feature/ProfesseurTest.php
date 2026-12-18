<?php

namespace Tests\Feature;

use App\Models\Professeur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class ProfesseurTest extends TestCase
{
    use MakesGraphQLRequests, RefreshDatabase;

    public function test_creation_puis_modification(): void
    {
        $id = $this->graphQL('mutation {
            createProfesseur(input: { nom: "Diop", prenom: "Awa", email: "awa.diop@isi.sn", taux_horaire: 7500 }) { id }
        }')->json('data.createProfesseur.id');

        $this->graphQL('mutation ($id: ID!) {
            updateProfesseur(id: $id, input: { specialite: "Informatique" }) { specialite taux_horaire }
        }', ['id' => $id])->assertExactJson([
            'data' => ['updateProfesseur' => ['specialite' => 'Informatique', 'taux_horaire' => 7500]],
        ]);
    }

    public function test_email_deja_utilise_par_un_professeur_actif_est_refuse(): void
    {
        Professeur::factory()->create(['email' => 'awa.diop@isi.sn']);

        $this->graphQL('mutation {
            createProfesseur(input: { nom: "X", prenom: "Y", email: "awa.diop@isi.sn" }) { id }
        }')->assertGraphQLValidationKeys(['input.email']);
    }

    public function test_email_d_un_professeur_supprime_est_reutilisable(): void
    {
        Professeur::factory()->create(['email' => 'awa.diop@isi.sn'])->delete();

        $this->graphQL('mutation {
            createProfesseur(input: { nom: "X", prenom: "Y", email: "awa.diop@isi.sn" }) { id }
        }')->assertGraphQLErrorFree();

        $this->assertSame(2, Professeur::withTrashed()->count());
    }

    public function test_modification_avec_l_email_d_un_autre_professeur_actif_est_refusee(): void
    {
        Professeur::factory()->create(['email' => 'awa.diop@isi.sn']);
        Professeur::factory()->create(['email' => 'ancien@isi.sn'])->delete();
        $prof = Professeur::factory()->create(['email' => 'moussa.fall@isi.sn']);

        $modifier = fn (string $email) => $this->graphQL('mutation ($id: ID!, $email: String!) {
            updateProfesseur(id: $id, input: { email: $email }) { email }
        }', ['id' => $prof->id, 'email' => $email]);

        $modifier('awa.diop@isi.sn')
            ->assertGraphQLErrorMessage('Cet email est déjà utilisé par un autre professeur.');
        $this->assertSame('moussa.fall@isi.sn', $prof->fresh()->email);

        // Son propre email, ou celui d'un professeur supprimé, restent acceptés.
        $modifier('moussa.fall@isi.sn')->assertGraphQLErrorFree();
        $modifier('ancien@isi.sn')->assertGraphQLErrorFree();
        $this->assertSame('ancien@isi.sn', $prof->fresh()->email);
    }

    public function test_suppression_soft_puis_restauration(): void
    {
        $prof = Professeur::factory()->create();

        $this->graphQL('mutation ($id: ID!) { deleteProfesseur(id: $id) { id } }', ['id' => $prof->id]);
        $this->assertSoftDeleted($prof);

        $this->graphQL('{ professeurs { id } }')->assertJsonCount(0, 'data.professeurs');
        $this->graphQL('{ professeurs(trashed: WITH) { id } }')->assertJsonCount(1, 'data.professeurs');
        $this->graphQL('{ professeurs(trashed: ONLY) { id } }')->assertJsonCount(1, 'data.professeurs');

        $this->graphQL('mutation ($id: ID!) { restoreProfesseur(id: $id) { id } }', ['id' => $prof->id]);
        $this->assertNotSoftDeleted($prof);
    }

    public function test_restauration_refusee_si_l_email_a_ete_repris(): void
    {
        $ancien = Professeur::factory()->create(['email' => 'awa.diop@isi.sn']);
        $ancien->delete();
        $nouveau = Professeur::factory()->create(['email' => 'awa.diop@isi.sn']);

        $restaurer = fn () => $this->graphQL('mutation ($id: ID!) { restoreProfesseur(id: $id) { id } }', ['id' => $ancien->id]);

        $restaurer()->assertGraphQLErrorMessage('Impossible de restaurer ce professeur : son email est déjà utilisé par un autre professeur.');
        $this->assertSoftDeleted($ancien);

        // Une fois l'email libéré, la restauration passe.
        $nouveau->delete();
        $restaurer()->assertGraphQLErrorFree();
        $this->assertNotSoftDeleted($ancien);
    }
}
