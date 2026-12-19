<?php

namespace Tests\Feature;

use App\Models\Affectation;
use App\Models\Classe;
use App\Models\Parametre;
use App\Models\Pointage;
use App\Models\Professeur;
use Database\Seeders\ParametreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreeDesAffectations;
use Tests\TestCase;

/** Une affectation qui a des pointages acceptés est figée, sauf sa date de fin. */
class AffectationPointeeTest extends TestCase
{
    use CreeDesAffectations, MakesGraphQLRequests, RefreshDatabase;

    private const VERROU = 'Cette affectation a déjà des pointages acceptés : seule la date de fin peut être modifiée. Pour changer le reste, terminez-la et créez-en une nouvelle à partir du lendemain.';

    private Affectation $affectation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->affectation = $this->creerAffectation([
            'jour_semaine' => 2, 'heure_debut' => '08:00', 'heure_fin' => '10:00',
            'date_debut' => '2026-10-01', 'date_fin' => '2027-06-30',
        ]);
    }

    private function pointage(string $date, string $statut = 'ACCEPTE'): Pointage
    {
        return Pointage::create([
            'affectation_id' => $this->affectation->id, 'date_cours' => $date,
            'pointe_at' => "{$date} 08:00:00", 'statut' => $statut,
            'motif_refus' => $statut === 'REFUSE' ? 'Hors plage' : null,
        ]);
    }

    private function modifier(array $input): TestResponse
    {
        return $this->graphQL('mutation ($id: ID!, $input: UpdateAffectationInput!) {
            updateAffectation(id: $id, input: $input) { id }
        }', ['id' => $this->affectation->id, 'input' => $input]);
    }

    /** Tous les champs, comme le formulaire du front les renvoie. */
    private function formulaire(array $surcharge = []): array
    {
        return $surcharge + [
            'professeur_id' => (string) $this->affectation->professeur_id,
            'cours_id' => (string) $this->affectation->cours_id,
            'classe_id' => (string) $this->affectation->classe_id,
            'jour_semaine' => 2, 'heure_debut' => '08:00', 'heure_fin' => '10:00',
            'date_debut' => '2026-10-01', 'date_fin' => '2027-06-30',
        ];
    }

    public static function champsVerrouilles(): array
    {
        return [
            'professeur' => [fn () => ['professeur_id' => Professeur::factory()->create()->id]],
            'cours' => [fn ($test) => ['cours_id' => $test->creerCours()]],
            'classe' => [fn () => ['classe_id' => Classe::factory()->create()->id]],
            'jour' => [fn () => ['jour_semaine' => 3]],
            'heure de début' => [fn () => ['heure_debut' => '08:30']],
            'heure de fin' => [fn () => ['heure_fin' => '12:00']],
            'date de début' => [fn () => ['date_debut' => '2026-11-01']],
        ];
    }

    #[DataProvider('champsVerrouilles')]
    public function test_champ_verrouille_apres_un_pointage_accepte(\Closure $changement): void
    {
        $this->pointage('2026-11-03');
        $avant = $this->affectation->fresh()->getAttributes();

        $this->modifier($this->formulaire($changement($this)))->assertGraphQLErrorMessage(self::VERROU);

        $this->assertSame($avant, $this->affectation->fresh()->getAttributes());
    }

    public function test_la_date_de_fin_reste_modifiable_mais_pas_avant_le_dernier_pointage_accepte(): void
    {
        $this->pointage('2026-11-03');
        $this->pointage('2026-11-10');
        $this->pointage('2026-11-17', 'REFUSE');

        // Le formulaire renvoie tous les champs, avec 08:00 au lieu de 08:00:00.
        $this->modifier($this->formulaire(['date_fin' => '2026-12-31']))->assertGraphQLErrorFree();
        $this->modifier(['date_fin' => '2026-11-10'])->assertGraphQLErrorFree();
        $this->modifier(['date_fin' => '2026-11-09'])
            ->assertGraphQLErrorMessage('La date de fin ne peut pas être avant le dernier pointage accepté (10/11/2026).');

        $this->assertSame('2026-11-10', $this->affectation->fresh()->date_fin->toDateString());
    }

    public function test_sans_pointage_accepte_tout_reste_modifiable(): void
    {
        $this->pointage('2026-11-03', 'REFUSE');
        $this->pointage('2026-11-10')->delete(); // annulé

        $this->modifier(['heure_fin' => '12:00', 'jour_semaine' => 4])->assertGraphQLErrorFree();

        $this->assertSame(4, $this->affectation->fresh()->jour_semaine);
    }

    public function test_une_affectation_pointee_peut_etre_supprimee_puis_restauree(): void
    {
        $this->pointage('2026-11-03');
        $this->affectation->delete();

        $this->graphQL('mutation ($id: ID!) { restoreAffectation(id: $id) { id } }', ['id' => $this->affectation->id])
            ->assertGraphQLErrorFree();
        $this->assertNotSoftDeleted($this->affectation);
    }

    public function test_dernier_pointage_accepte_est_expose_sans_requete_par_ligne(): void
    {
        $this->pointage('2026-11-03');
        $this->pointage('2026-11-10');
        $this->pointage('2026-11-17')->delete();
        $this->pointage('2026-11-24', 'REFUSE');

        $lire = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $lignes = $this->graphQL('{ affectations { id dernier_pointage_accepte { date_cours } } }')
                ->assertGraphQLErrorFree()->json('data.affectations');

            return [collect($lignes)->pluck('dernier_pointage_accepte.date_cours', 'id'), count(DB::getQueryLog())];
        };

        [$dates, $requetes] = $lire();
        $this->assertSame('2026-11-10', $dates[$this->affectation->id]);

        foreach ([3, 4, 5] as $jour) {
            $this->creerAffectation(['jour_semaine' => $jour]);
        }

        [$dates, $requetesApres] = $lire();
        $this->assertCount(4, $dates);
        $this->assertCount(1, $dates->filter());
        $this->assertSame($requetes, $requetesApres);
    }

    private function restaurer(Pointage $pointage): TestResponse
    {
        return $this->graphQL('mutation ($id: ID!) { restorePointage(id: $id) { id } }', ['id' => $pointage->id]);
    }

    public static function modificationsApresSuppression(): array
    {
        return [
            'jour' => [fn () => ['jour_semaine' => 3], "l'affectation n'a plus lieu ce jour de la semaine"],
            'heure de début' => [fn () => ['heure_debut' => '09:00'], "l'heure du pointage n'est plus dans la plage autorisée pour ce cours"],
            'période' => [fn () => ['date_fin' => '2026-10-31'], "sa date est en dehors de la période de l'affectation"],
            // Ces deux-là changent la facture sans toucher au jour, à la plage ni à la période.
            'heure de fin' => [fn () => ['heure_fin' => '12:00'], "son affectation a été modifiée depuis qu'il a été supprimé"],
            'professeur' => [fn () => ['professeur_id' => Professeur::factory()->create()->id], "son affectation a été modifiée depuis qu'il a été supprimé"],
        ];
    }

    #[DataProvider('modificationsApresSuppression')]
    public function test_un_pointage_qui_ne_correspond_plus_a_l_affectation_n_est_pas_restaurable(\Closure $changement, string $raison): void
    {
        $pointage = $this->pointage('2026-11-03');
        $pointage->delete();
        $this->modifier($changement())->assertGraphQLErrorFree();

        $this->restaurer($pointage)->assertGraphQLErrorMessage("Impossible de restaurer ce pointage : {$raison}.");
        $this->assertSoftDeleted($pointage);
    }

    public function test_un_pointage_dont_le_creneau_a_ete_repointe_n_est_pas_restaurable(): void
    {
        $pointage = $this->pointage('2026-11-03');
        $pointage->delete();
        $this->pointage('2026-11-03');

        $this->restaurer($pointage)->assertGraphQLErrorMessage('Impossible de restaurer ce pointage : ce professeur a un autre pointage accepté ce jour-là, sur le même créneau ou un créneau qui le chevauche.');
    }

    public function test_un_pointage_qui_correspond_toujours_est_restaurable(): void
    {
        $this->seed(ParametreSeeder::class);
        $pointage = $this->pointage('2026-11-03');
        $pointage->update(['pointe_at' => '2026-11-03 07:35:00']);
        $refus = $this->pointage('2026-11-03', 'REFUSE');
        $pointage->delete();
        $refus->delete();

        // Ni une nouvelle date de fin qui couvre encore la séance, ni une tolérance réduite ne l'empêchent.
        $this->modifier($this->formulaire(['date_fin' => '2026-12-31']))->assertGraphQLErrorFree();
        Parametre::where('cle', 'tolerance_minutes')->update(['valeur' => '10']);

        $this->restaurer($pointage)->assertGraphQLErrorFree();
        $this->assertNotSoftDeleted($pointage);
        $this->restaurer($refus)->assertGraphQLErrorFree();
    }
}
