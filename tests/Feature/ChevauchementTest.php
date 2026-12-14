<?php

namespace Tests\Feature;

use App\Models\Affectation;
use GraphQL\Error\Error;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreeDesAffectations;
use Tests\TestCase;

/**
 * T10 : refus des créneaux qui se chevauchent.
 * Base : mardi (jour_semaine = 2) de 08:00 à 10:00.
 */
class ChevauchementTest extends TestCase
{
    use CreeDesAffectations, RefreshDatabase;

    private Affectation $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = $this->creerAffectation();
    }

    public function test_meme_professeur_sur_un_creneau_qui_chevauche_est_refuse(): void
    {
        $this->expectException(Error::class);
        $this->expectExceptionMessage("Ce professeur a déjà un cours sur ce créneau (affectation n°{$this->base->id}).");

        $this->creerAffectation([
            'professeur_id' => $this->base->professeur_id,
            'heure_debut' => '09:00',
            'heure_fin' => '11:00',
        ]);
    }

    public function test_meme_classe_sur_un_creneau_qui_chevauche_est_refusee(): void
    {
        $this->expectException(Error::class);
        $this->expectExceptionMessage("Cette classe a déjà un cours sur ce créneau (affectation n°{$this->base->id}).");

        $this->creerAffectation([
            'classe_id' => $this->base->classe_id,
            'heure_debut' => '07:00',
            'heure_fin' => '08:30',
        ]);
    }

    public function test_creneau_qui_touche_sans_chevaucher_est_accepte(): void
    {
        $this->creerAffectation([
            'professeur_id' => $this->base->professeur_id,
            'classe_id' => $this->base->classe_id,
            'heure_debut' => '10:00',
            'heure_fin' => '12:00',
        ]);

        $this->assertSame(2, Affectation::count());
    }

    public function test_meme_creneau_un_autre_jour_est_accepte(): void
    {
        $this->creerAffectation([
            'professeur_id' => $this->base->professeur_id,
            'classe_id' => $this->base->classe_id,
            'jour_semaine' => 3,
        ]);

        $this->assertSame(2, Affectation::count());
    }

    public function test_meme_creneau_sur_des_periodes_qui_ne_se_croisent_pas_est_accepte(): void
    {
        $this->creerAffectation([
            'professeur_id' => $this->base->professeur_id,
            'date_debut' => '2027-07-01',
            'date_fin' => '2027-12-31',
        ]);

        $this->assertSame(2, Affectation::count());
    }

    public function test_modifier_la_base_ne_la_met_pas_en_conflit_avec_elle_meme(): void
    {
        $this->base->update(['heure_fin' => '10:30']);

        $this->assertSame('10:30', substr($this->base->fresh()->heure_fin, 0, 5));
    }

    public function test_une_affectation_supprimee_ne_bloque_pas_le_creneau(): void
    {
        $this->base->delete();

        $this->creerAffectation(['professeur_id' => $this->base->professeur_id]);

        $this->assertSame(1, Affectation::count());
    }

    public function test_restaurer_une_affectation_en_conflit_est_refuse(): void
    {
        $this->base->delete();
        $this->creerAffectation(['professeur_id' => $this->base->professeur_id]);

        $this->expectException(Error::class);
        $this->expectExceptionMessage('Ce professeur a déjà un cours sur ce créneau');

        $this->base->restore();
    }

    public function test_heure_de_fin_avant_l_heure_de_debut_est_refusee(): void
    {
        $this->expectException(Error::class);
        $this->expectExceptionMessage("L'heure de fin doit être après l'heure de début.");

        $this->creerAffectation(['jour_semaine' => 5, 'heure_debut' => '10:00', 'heure_fin' => '09:00']);
    }

    public function test_date_de_fin_avant_la_date_de_debut_est_refusee(): void
    {
        $this->expectException(Error::class);
        $this->expectExceptionMessage('La date de fin doit être le jour de la date de début ou après.');

        $this->creerAffectation(['jour_semaine' => 5, 'date_debut' => '2027-01-10', 'date_fin' => '2027-01-09']);
    }
}
