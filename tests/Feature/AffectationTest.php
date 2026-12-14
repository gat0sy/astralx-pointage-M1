<?php

namespace Tests\Feature;

use App\Models\Affectation;
use App\Models\Classe;
use App\Models\Professeur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\CreeDesAffectations;
use Tests\TestCase;

class AffectationTest extends TestCase
{
    use CreeDesAffectations, MakesGraphQLRequests, RefreshDatabase;

    private const CREER = 'mutation ($input: CreateAffectationInput!) {
        createAffectation(input: $input) {
            id jour_semaine heure_debut heure_fin date_debut date_fin
            professeur { id } classe { id }
        }
    }';

    private function input(array $surcharge = []): array
    {
        return $surcharge + [
            'professeur_id' => Professeur::factory()->create()->id,
            'cours_id' => $this->creerCours(),
            'classe_id' => Classe::factory()->create()->id,
            'jour_semaine' => 2,
            'heure_debut' => '08:00',
            'heure_fin' => '10:00',
            'date_debut' => '2026-10-01',
            'date_fin' => '2027-06-30',
        ];
    }

    public function test_creation_via_graphql(): void
    {
        $input = $this->input();

        $reponse = $this->graphQL(self::CREER, ['input' => $input])->assertGraphQLErrorFree();

        $this->assertSame((string) $input['professeur_id'], $reponse->json('data.createAffectation.professeur.id'));
        $this->assertSame((string) $input['classe_id'], $reponse->json('data.createAffectation.classe.id'));
        $this->assertSame('2026-10-01', $reponse->json('data.createAffectation.date_debut'));
        $this->assertSame(1, Affectation::count());
    }

    public function test_creneau_en_conflit_via_graphql_renvoie_un_message_clair(): void
    {
        $base = $this->creerAffectation();

        $this->graphQL(self::CREER, ['input' => $this->input([
            'professeur_id' => $base->professeur_id,
            'heure_debut' => '09:00',
            'heure_fin' => '11:00',
        ])])->assertGraphQLErrorMessage("Ce professeur a déjà un cours sur ce créneau (affectation n°{$base->id}).");

        $this->assertSame(1, Affectation::count());
    }

    public function test_heures_inversees_via_graphql_renvoient_un_message_clair_et_non_une_erreur_postgresql(): void
    {
        $this->graphQL(self::CREER, ['input' => $this->input(['heure_debut' => '10:00', 'heure_fin' => '09:00'])])
            ->assertGraphQLErrorMessage("L'heure de fin doit être après l'heure de début.");
    }

    public function test_format_d_heure_invalide_est_refuse_par_la_validation(): void
    {
        $this->graphQL(self::CREER, ['input' => $this->input(['heure_debut' => '8h'])])
            ->assertGraphQLValidationKeys(['input.heure_debut']);
    }

    public function test_suppression_puis_restauration(): void
    {
        $affectation = $this->creerAffectation();

        $this->graphQL('mutation ($id: ID!) { deleteAffectation(id: $id) { id } }', ['id' => $affectation->id]);
        $this->assertSoftDeleted($affectation);
        $this->graphQL('{ affectations { id } }')->assertJsonCount(0, 'data.affectations');
        $this->graphQL('{ affectations(trashed: WITH) { id } }')->assertJsonCount(1, 'data.affectations');

        $this->graphQL('mutation ($id: ID!) { restoreAffectation(id: $id) { id } }', ['id' => $affectation->id]);
        $this->assertNotSoftDeleted($affectation);
    }

    public function test_supprimer_un_professeur_avec_une_affectation_active_est_refuse(): void
    {
        $affectation = $this->creerAffectation();

        $this->graphQL('mutation ($id: ID!) { deleteProfesseur(id: $id) { id } }', ['id' => $affectation->professeur_id])
            ->assertGraphQLErrorMessage('Impossible de supprimer ce professeur : il a encore des affectations actives.');
        $this->assertNotSoftDeleted($affectation->professeur);

        // Une fois l'affectation supprimée, le professeur peut l'être.
        $affectation->delete();
        $this->graphQL('mutation ($id: ID!) { deleteProfesseur(id: $id) { id } }', ['id' => $affectation->professeur_id])
            ->assertGraphQLErrorFree();
        $this->assertSoftDeleted($affectation->professeur);
    }

    public function test_supprimer_une_classe_avec_une_affectation_active_est_refuse(): void
    {
        $affectation = $this->creerAffectation();

        $this->graphQL('mutation ($id: ID!) { deleteClasse(id: $id) { id } }', ['id' => $affectation->classe_id])
            ->assertGraphQLErrorMessage('Impossible de supprimer cette classe : elle a encore des affectations actives.');
        $this->assertNotSoftDeleted($affectation->classe);

        $affectation->delete();
        $this->graphQL('mutation ($id: ID!) { deleteClasse(id: $id) { id } }', ['id' => $affectation->classe_id])
            ->assertGraphQLErrorFree();
        $this->assertSoftDeleted($affectation->classe);
    }

    public function test_une_ancienne_affectation_garde_son_professeur_supprime(): void
    {
        $affectation = $this->creerAffectation();
        $affectation->delete();
        $affectation->professeur->delete();

        $this->graphQL('query ($id: ID!) { affectation(id: $id, trashed: WITH) { professeur { id deleted_at } } }', ['id' => $affectation->id])
            ->assertJsonPath('data.affectation.professeur.id', (string) $affectation->professeur_id)
            ->assertJsonPath('data.affectation.professeur.deleted_at', fn ($d) => $d !== null);
    }
}
