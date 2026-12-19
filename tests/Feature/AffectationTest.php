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

    private const SUPPRIMER_PROF = 'mutation ($id: ID!) { deleteProfesseur(id: $id) { id } }';

    private const RESTAURER_PROF = 'mutation ($id: ID!) { restoreProfesseur(id: $id) { affectations_non_restaurees } }';

    public function test_supprimer_un_professeur_supprime_ses_affectations_et_le_restaurer_les_ramene(): void
    {
        $affectation = $this->creerAffectation();
        $prof = $affectation->professeur;
        $avant = $this->creerAffectation(['professeur_id' => $prof->id, 'jour_semaine' => 3]);
        $avant->delete(); // supprimée seule, avant le professeur
        $autre = $this->creerAffectation(['jour_semaine' => 4]);

        $this->graphQL('query ($id: ID! ) { professeur(id: $id) { nb_affectations } }', ['id' => $prof->id])
            ->assertJsonPath('data.professeur.nb_affectations', 1);

        $this->graphQL(self::SUPPRIMER_PROF, ['id' => $prof->id])->assertGraphQLErrorFree();
        $this->assertSoftDeleted($prof);
        $this->assertSoftDeleted($affectation);
        $this->assertNotSoftDeleted($autre);

        $this->graphQL(self::RESTAURER_PROF, ['id' => $prof->id])
            ->assertGraphQLErrorFree()
            ->assertJsonPath('data.restoreProfesseur.affectations_non_restaurees', []);
        $this->assertNotSoftDeleted($prof);
        $this->assertNotSoftDeleted($affectation);
        $this->assertSoftDeleted($avant);
    }

    public function test_restaurer_un_professeur_signale_les_affectations_impossibles_a_restaurer(): void
    {
        $prise = $this->creerAffectation();
        $prof = $prise->professeur;
        $sansClasse = $this->creerAffectation(['professeur_id' => $prof->id, 'jour_semaine' => 3]);
        $libre = $this->creerAffectation(['professeur_id' => $prof->id, 'jour_semaine' => 4]);

        $this->graphQL(self::SUPPRIMER_PROF, ['id' => $prof->id]);
        $remplacante = $this->creerAffectation(['classe_id' => $prise->classe_id]);
        $sansClasse->classe->delete();

        $this->graphQL(self::RESTAURER_PROF, ['id' => $prof->id])
            ->assertGraphQLErrorFree()
            ->assertJsonPath('data.restoreProfesseur.affectations_non_restaurees', [
                "{$prise->libelle()} : Cette classe a déjà un cours sur ce créneau (affectation n°{$remplacante->id}).",
                "{$sansClasse->libelle()} : Impossible de restaurer cette affectation : sa classe est supprimée. Restaurez-la d'abord.",
            ]);
        $this->assertNotSoftDeleted($prof);
        $this->assertNotSoftDeleted($libre);
        $this->assertSoftDeleted($prise);
        $this->assertSoftDeleted($sansClasse);
    }

    public function test_une_affectation_bloquee_revient_en_supprimant_puis_restaurant_a_nouveau_le_professeur(): void
    {
        $prise = $this->creerAffectation();
        $prof = $prise->professeur;
        $sansClasse = $this->creerAffectation(['professeur_id' => $prof->id, 'jour_semaine' => 3]);

        $this->graphQL(self::SUPPRIMER_PROF, ['id' => $prof->id])->assertGraphQLErrorFree();
        $remplacante = $this->creerAffectation(['classe_id' => $prise->classe_id]);
        $sansClasse->classe->delete();
        $this->graphQL(self::RESTAURER_PROF, ['id' => $prof->id])
            ->assertJsonCount(2, 'data.restoreProfesseur.affectations_non_restaurees');

        // On corrige les deux causes, puis on recommence.
        $remplacante->delete();
        $sansClasse->classe->restore();
        $this->graphQL(self::SUPPRIMER_PROF, ['id' => $prof->id])->assertGraphQLErrorFree();
        $this->graphQL(self::RESTAURER_PROF, ['id' => $prof->id])
            ->assertGraphQLErrorFree()
            ->assertJsonPath('data.restoreProfesseur.affectations_non_restaurees', []);

        $this->assertNotSoftDeleted($prise);
        $this->assertNotSoftDeleted($sansClasse);
        $this->assertSoftDeleted($remplacante);
    }

    public function test_restaurer_une_affectation_dont_le_professeur_est_supprime_est_refuse(): void
    {
        $affectation = $this->creerAffectation();
        $affectation->professeur->delete();

        $this->graphQL('mutation ($id: ID!) { restoreAffectation(id: $id) { id } }', ['id' => $affectation->id])
            ->assertGraphQLErrorMessage("Impossible de restaurer cette affectation : son professeur est supprimé. Restaurez-le d'abord.");
        $this->assertSoftDeleted($affectation);
    }

    public function test_supprimer_une_classe_avec_une_affectation_active_est_refuse(): void
    {
        $affectation = $this->creerAffectation();
        $deuxieme = $this->creerAffectation(['classe_id' => $affectation->classe_id, 'jour_semaine' => 3]);

        $this->graphQL('mutation ($id: ID!) { deleteClasse(id: $id) { id } }', ['id' => $affectation->classe_id])
            ->assertGraphQLErrorMessage("Impossible de supprimer cette classe : elle a encore 2 affectations actives, pour 2 professeurs. Supprimez-les d'abord.");
        $this->assertNotSoftDeleted($affectation->classe);

        $affectation->delete();
        $deuxieme->delete();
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
