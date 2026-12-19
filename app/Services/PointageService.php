<?php

namespace App\Services;

use App\Models\Affectation;
use App\Models\Parametre;
use App\Models\Pointage;
use Carbon\Carbon;
use GraphQL\Error\Error;
use Illuminate\Database\UniqueConstraintViolationException;

class PointageService
{
    public function pointer(int $affectationId): Pointage
    {
        $affectation = Affectation::find($affectationId);

        if (! $affectation) {
            throw new Error('Affectation introuvable ou supprimée.');
        }

        $maintenant = now();
        $tolerance = (int) Parametre::valeur('tolerance_minutes', 30);
        $debutCours = $maintenant->copy()->setTimeFromTimeString($affectation->heure_debut);
        $ouverture = $debutCours->copy()->subMinutes($tolerance);
        $fermeture = $debutCours->copy()->addMinutes($tolerance);

        $motif = match (true) {
            $maintenant->dayOfWeekIso !== $affectation->jour_semaine
                => "Pas de cours prévu aujourd'hui pour cette affectation.",
            $maintenant->lt($affectation->date_debut->copy()->startOfDay())
                || $maintenant->gt($affectation->date_fin->copy()->endOfDay())
                => "La date du jour est en dehors de la période de l'affectation.",
            $maintenant->lt($ouverture) || $maintenant->gt($fermeture)
                => "Hors plage : pointage possible de {$ouverture->format('H:i')} à {$fermeture->format('H:i')}.",
            $this->dejaPointe($affectation, $maintenant)
                => 'Déjà pointé pour cette séance.',
            Pointage::accepteSurLeCreneauDe($affectation, $maintenant->toDateString())->exists()
                => "Ce professeur a déjà pointé aujourd'hui sur un créneau qui chevauche celui-ci.",
            default => null,
        };

        $donnees = [
            'affectation_id' => $affectation->id,
            'date_cours' => $maintenant->toDateString(),
            'pointe_at' => $maintenant,
            'statut' => $motif ? 'REFUSE' : 'ACCEPTE',
            'motif_refus' => $motif,
        ];

        try {
            return Pointage::create($donnees);
        } catch (UniqueConstraintViolationException) {
            // Deux pointages acceptés arrivés au même instant : l'index de la base a bloqué le second.
            return Pointage::create(['statut' => 'REFUSE', 'motif_refus' => 'Déjà pointé pour cette séance.'] + $donnees);
        }
    }

    private function dejaPointe(Affectation $affectation, Carbon $jour): bool
    {
        return Pointage::where('affectation_id', $affectation->id)
            ->whereDate('date_cours', $jour->toDateString())
            ->where('statut', 'ACCEPTE')
            ->exists();
    }
}