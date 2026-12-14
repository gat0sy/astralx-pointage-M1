<?php

namespace Tests;

use App\Models\Affectation;
use App\Models\Classe;
use App\Models\Cours;
use App\Models\Professeur;

/**
 * Aide pour les tests qui créent des affectations.
 */
trait CreeDesAffectations
{
    protected function creerCours(): int
    {
        return Cours::factory()->create()->id;
    }

    /**
     * Crée une affectation valide ; par défaut le mardi de 08:00 à 10:00,
     * avec un nouveau professeur, un nouveau cours et une nouvelle classe.
     */
    protected function creerAffectation(array $attributs = []): Affectation
    {
        return Affectation::create($attributs + [
            'professeur_id' => $attributs['professeur_id'] ?? Professeur::factory()->create()->id,
            'cours_id' => $attributs['cours_id'] ?? $this->creerCours(),
            'classe_id' => $attributs['classe_id'] ?? Classe::factory()->create()->id,
            'jour_semaine' => 2,
            'heure_debut' => '08:00',
            'heure_fin' => '10:00',
            'date_debut' => '2026-10-01',
            'date_fin' => '2027-06-30',
        ]);
    }
}
