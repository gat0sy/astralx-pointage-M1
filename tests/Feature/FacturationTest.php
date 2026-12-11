<?php

namespace Tests\Feature;

use App\Models\Affectation;
use App\Models\Facture;
use App\Models\Professeur;
use Database\Seeders\ParametreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreeDesAffectations;
use Tests\TestCase;

/**
 * T12 : facturation mensuelle.
 * Base : professeur à 5000 FCFA/h, affectation le mardi de 08:00 à 10:00 (2 h),
 * du 2026-10-01 au 2027-06-30. Mardis de décembre 2026 : 1, 8, 15, 22, 29.
 */
class FacturationTest extends TestCase
{
    use CreeDesAffectations, MakesGraphQLRequests, RefreshDatabase;

    private const GENERER = 'mutation ($professeur_id: ID!, $mois: String!) {
        genererFacture(professeur_id: $professeur_id, mois: $mois) {
            id mois total_heures taux_horaire montant
            lignes { pointage_id date_cours duree_heures montant }
        }
    }';

    private Professeur $professeur;

    private Affectation $affectation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ParametreSeeder::class);

        $this->professeur = Professeur::factory()->create(['taux_horaire' => 5000]);
        $this->affectation = $this->creerAffectation(['professeur_id' => $this->professeur->id]);
    }

    /** Pointage inséré directement : le modèle Pointage (développeur C) n'est pas encore sur main. */
    private function pointer(string $date, string $statut = 'ACCEPTE', bool $supprime = false, ?Affectation $affectation = null): int
    {
        return DB::table('pointages')->insertGetId([
            'affectation_id' => ($affectation ?? $this->affectation)->id,
            'date_cours' => $date,
            'pointe_at' => "{$date} 08:05:00",
            'statut' => $statut,
            'motif_refus' => $statut === 'REFUSE' ? 'Hors de la plage de tolérance' : null,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => $supprime ? now() : null,
        ]);
    }

    private function generer(string $mois, ?int $professeurId = null)
    {
        return $this->graphQL(self::GENERER, [
            'professeur_id' => $professeurId ?? $this->professeur->id,
            'mois' => $mois,
        ]);
    }

    public function test_seuls_les_pointages_acceptes_non_annules_du_mois_sont_factures(): void
    {
        $p1 = $this->pointer('2026-12-01');
        $p2 = $this->pointer('2026-12-08');
        $this->pointer('2026-12-15', 'REFUSE');
        $this->pointer('2026-11-24');                    // autre mois
        $this->pointer('2026-12-22', supprime: true);    // pointage annulé

        $facture = $this->generer('2026-12')->assertGraphQLErrorFree()->json('data.genererFacture');

        $this->assertEquals(4.0, $facture['total_heures']);
        $this->assertEquals(5000.0, $facture['taux_horaire']);
        $this->assertSame(20000, $facture['montant']);
        $this->assertSame([(string) $p1, (string) $p2], array_column($facture['lignes'], 'pointage_id'));
        $this->assertSame(['2026-12-01', '2026-12-08'], array_column($facture['lignes'], 'date_cours'));
        $this->assertEquals([2.0, 2.0], array_column($facture['lignes'], 'duree_heures'));
        $this->assertSame([10000, 10000], array_column($facture['lignes'], 'montant'));
    }

    public function test_generer_deux_fois_le_meme_mois_renvoie_un_message_clair(): void
    {
        $this->pointer('2026-12-01');
        $this->generer('2026-12')->assertGraphQLErrorFree();

        $this->generer('2026-12')
            ->assertGraphQLErrorMessage('La facture de 2026-12 existe déjà pour ce professeur. Supprimez-la pour la régénérer.');

        $this->assertSame(1, Facture::withTrashed()->count());
    }

    public function test_supprimer_puis_regenerer_fonctionne(): void
    {
        $this->pointer('2026-12-01');
        $id = $this->generer('2026-12')->json('data.genererFacture.id');

        $this->graphQL('mutation ($id: ID!) { deleteFacture(id: $id) { id } }', ['id' => $id])->assertGraphQLErrorFree();
        $this->pointer('2026-12-08'); // un pointage ajouté depuis : la nouvelle facture en tient compte

        $this->generer('2026-12')->assertGraphQLErrorFree()
            ->assertJsonPath('data.genererFacture.total_heures', fn ($h) => $h == 4.0);

        $this->assertSame(2, Facture::withTrashed()->count());
        $this->assertSame(1, Facture::onlyTrashed()->count());
    }

    public function test_restaurer_une_facture_quand_le_mois_est_deja_refacture_renvoie_un_message_clair(): void
    {
        $ancienne = $this->generer('2026-12')->json('data.genererFacture.id');
        $this->graphQL('mutation ($id: ID!) { deleteFacture(id: $id) { id } }', ['id' => $ancienne]);
        $this->generer('2026-12')->assertGraphQLErrorFree();

        $this->graphQL('mutation ($id: ID!) { restoreFacture(id: $id) { id } }', ['id' => $ancienne])
            ->assertGraphQLErrorMessage("Impossible de restaurer cette facture : une autre facture de 2026-12 existe déjà pour ce professeur. Supprimez-la d'abord.");

        $this->assertSoftDeleted('factures', ['id' => $ancienne]);
    }

    public function test_professeur_sans_taux_horaire_utilise_le_taux_par_defaut(): void
    {
        $sansTaux = Professeur::factory()->create(['taux_horaire' => null]);
        $affectation = $this->creerAffectation(['professeur_id' => $sansTaux->id, 'jour_semaine' => 3]);
        $this->pointer('2026-12-02', affectation: $affectation);

        $facture = $this->generer('2026-12', $sansTaux->id)->assertGraphQLErrorFree()->json('data.genererFacture');

        $this->assertEquals(5000.0, $facture['taux_horaire']); // taux_horaire_defaut du ParametreSeeder
        $this->assertSame(10000, $facture['montant']);
    }

    public function test_affectation_supprimee_apres_les_pointages_est_quand_meme_facturee(): void
    {
        $this->pointer('2026-12-01');
        $this->affectation->delete();

        $this->generer('2026-12')->assertGraphQLErrorFree()
            ->assertJsonPath('data.genererFacture.total_heures', fn ($h) => $h == 2.0);
    }

    public function test_professeur_supprime_depuis_peut_etre_facture(): void
    {
        $this->pointer('2026-12-01');
        $this->affectation->delete();
        $this->professeur->delete();

        $this->generer('2026-12')->assertGraphQLErrorFree()
            ->assertJsonPath('data.genererFacture.montant', 10000);
    }

    public function test_mois_invalide_est_refuse_par_la_validation(): void
    {
        $this->generer('2026-13')->assertGraphQLValidationKeys(['mois']);
        $this->generer('2026-1')->assertGraphQLValidationKeys(['mois']);

        $this->assertSame(0, Facture::withTrashed()->count());
    }

    public function test_mois_sans_pointage_donne_une_facture_a_zero(): void
    {
        $facture = $this->generer('2027-01')->assertGraphQLErrorFree()->json('data.genererFacture');

        $this->assertEquals(0.0, $facture['total_heures']);
        $this->assertSame(0, $facture['montant']);
        $this->assertSame([], $facture['lignes']);
    }

    public function test_une_facture_generee_est_figee(): void
    {
        $this->pointer('2026-12-01');
        $this->generer('2026-12');

        // Changer le taux ensuite ne modifie pas la facture déjà générée.
        $this->professeur->update(['taux_horaire' => 9000]);

        $this->graphQL('{ factures { taux_horaire montant } }')
            ->assertJsonPath('data.factures.0.taux_horaire', fn ($t) => $t == 5000.0)
            ->assertJsonPath('data.factures.0.montant', 10000);
    }

    /**
     * Créneau de 1 h 20 (08:00–09:20), 3 pointages. Montants en FCFA entiers, calculés
     * sur les minutes : 80 × 7500 / 60 = 10000 exactement ; 80 × 7000 / 60 = 9333,33 → 9333.
     * Le total est exactement la somme des lignes.
     */
    #[DataProvider('tauxPourCreneauDe1h20')]
    public function test_montants_en_fcfa_entiers_et_total_egal_a_la_somme_des_lignes(int $taux, int $montantLigne, int $total): void
    {
        $professeur = Professeur::factory()->create(['taux_horaire' => $taux]);
        $affectation = $this->creerAffectation([
            'professeur_id' => $professeur->id,
            'jour_semaine' => 4,
            'heure_debut' => '08:00',
            'heure_fin' => '09:20',
        ]);
        foreach (['2026-12-03', '2026-12-10', '2026-12-17'] as $jeudi) {
            $this->pointer($jeudi, affectation: $affectation);
        }

        $facture = $this->generer('2026-12', $professeur->id)->assertGraphQLErrorFree()->json('data.genererFacture');
        $montants = array_column($facture['lignes'], 'montant');

        $this->assertSame([$montantLigne, $montantLigne, $montantLigne], $montants);
        $this->assertSame($total, $facture['montant']);
        $this->assertSame(array_sum($montants), $facture['montant']);
        $this->assertEquals([1.33, 1.33, 1.33], array_column($facture['lignes'], 'duree_heures'));
        $this->assertEquals(4.0, $facture['total_heures']);
    }

    public static function tauxPourCreneauDe1h20(): array
    {
        return [
            '7500 FCFA' => [7500, 10000, 30000],
            '7000 FCFA' => [7000, 9333, 27999],
        ];
    }
}
