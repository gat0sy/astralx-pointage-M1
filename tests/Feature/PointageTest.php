<?php

namespace Tests\Feature;

use App\Models\Affectation;
use App\Models\Parametre;
use Database\Seeders\ParametreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PointageTest extends TestCase
{
    use RefreshDatabase, MakesGraphQLRequests;

    private Affectation $affectation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ParametreSeeder::class);

        $this->affectation = Affectation::factory()->create([
            'jour_semaine' => 2, // mardi
            'heure_debut' => '08:00',
            'heure_fin' => '10:00',
            'date_debut' => '2026-10-01',
            'date_fin' => '2027-06-30',
        ]);
    }

    private function pointerA(string $moment): array
    {
        $this->travelTo(Carbon::parse($moment));

        return $this->graphQL(
            'mutation ($id: ID!) { pointer(affectation_id: $id) { statut motif_refus } }',
            ['id' => $this->affectation->id]
        )->json('data.pointer');
    }

    public static function moments(): array
    {
        return [
            '-31 min' => ['2026-12-15 07:29:00', 'REFUSE'],
            '-30 min' => ['2026-12-15 07:30:00', 'ACCEPTE'],
            "à l'heure" => ['2026-12-15 08:00:00', 'ACCEPTE'],
            '+30 min' => ['2026-12-15 08:30:00', 'ACCEPTE'],
            '+31 min' => ['2026-12-15 08:31:00', 'REFUSE'],
            'mauvais jour' => ['2026-12-16 08:00:00', 'REFUSE'],
            'hors période' => ['2027-07-06 08:00:00', 'REFUSE'],
        ];
    }

    #[DataProvider('moments')]
    public function test_regle_de_pointage(string $moment, string $attendu): void
    {
        $this->assertSame($attendu, $this->pointerA($moment)['statut']);
    }

    public function test_un_seul_pointage_accepte_par_seance(): void
    {
        $this->assertSame('ACCEPTE', $this->pointerA('2026-12-15 08:00:00')['statut']);

        $second = $this->pointerA('2026-12-15 08:05:00');
        $this->assertSame('REFUSE', $second['statut']);
        $this->assertSame('Déjà pointé pour cette séance.', $second['motif_refus']);
    }

    public function test_la_tolerance_vient_du_parametrage(): void
    {
        Parametre::where('cle', 'tolerance_minutes')->update(['valeur' => '15']);

        $this->assertSame('REFUSE', $this->pointerA('2026-12-15 08:20:00')['statut']);
    }

    public function test_les_refus_sont_enregistres(): void
    {
        $this->pointerA('2026-12-15 09:00:00');

        $this->assertDatabaseHas('pointages', [
            'affectation_id' => $this->affectation->id,
            'statut' => 'REFUSE',
        ]);
    }

    public function test_un_meme_creneau_ne_peut_pas_etre_pointe_deux_fois_via_une_autre_affectation(): void
    {
        $this->assertSame('ACCEPTE', $this->pointerA('2026-12-15 08:00:00')['statut']);

        // Supprimer l'affectation pointée puis la recréer ne permet pas de repointer la séance.
        $creneau = $this->affectation->only(['professeur_id', 'cours_id', 'classe_id', 'jour_semaine', 'date_debut', 'date_fin']);
        $this->affectation->delete();
        $this->affectation = Affectation::factory()->create(['heure_debut' => '08:15', 'heure_fin' => '10:00'] + $creneau);

        $second = $this->pointerA('2026-12-15 08:10:00');
        $this->assertSame('REFUSE', $second['statut']);
        $this->assertSame("Ce professeur a déjà pointé aujourd'hui sur un créneau qui chevauche celui-ci.", $second['motif_refus']);

        // La semaine suivante, la nouvelle affectation se pointe normalement.
        $this->assertSame('ACCEPTE', $this->pointerA('2026-12-22 08:10:00')['statut']);

        // Un créneau qui touche le premier sans le chevaucher reste accepté, comme celui d'un autre professeur.
        $this->affectation = Affectation::factory()->create(['heure_debut' => '10:00', 'heure_fin' => '12:00'] + $creneau);
        $this->assertSame('ACCEPTE', $this->pointerA('2026-12-15 10:00:00')['statut']);
        $this->affectation = Affectation::factory()->create([
            'jour_semaine' => 2, 'heure_debut' => '08:00', 'heure_fin' => '10:00',
            'date_debut' => '2026-10-01', 'date_fin' => '2027-06-30',
        ]);
        $this->assertSame('ACCEPTE', $this->pointerA('2026-12-15 08:00:00')['statut']);
    }
}
