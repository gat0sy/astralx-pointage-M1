<?php

namespace App\Services;

use App\Models\Facture;
use App\Models\Parametre;
use App\Models\Professeur;
use Carbon\Carbon;
use GraphQL\Error\Error;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Génère la facture mensuelle d'un professeur (T12).
 *
 * Lit les pointages avec le query builder et non un modèle Pointage :
 * le modèle du développeur C n'est pas encore sur main.
 */
class FacturationService
{
    public function generer(int $professeurId, string $mois): Facture
    {
        $debut = Carbon::createFromFormat('Y-m-d', $mois.'-01')->startOfDay();
        $fin = $debut->copy()->endOfMonth();

        // withTrashed : on peut facturer un professeur supprimé depuis.
        $professeur = Professeur::withTrashed()->findOrFail($professeurId);

        if (Facture::where('professeur_id', $professeurId)->where('mois', $mois)->exists()) {
            throw $this->dejaFacture($mois);
        }

        $taux = (float) ($professeur->taux_horaire ?? Parametre::valeur('taux_horaire_defaut', 0));

        // Pas de filtre sur affectations.deleted_at : un cours qui a eu lieu est facturé
        // même si son affectation a été supprimée depuis.
        $pointages = DB::table('pointages')
            ->join('affectations', 'affectations.id', '=', 'pointages.affectation_id')
            ->where('affectations.professeur_id', $professeurId)
            ->where('pointages.statut', 'ACCEPTE')
            ->whereNull('pointages.deleted_at') // un pointage supprimé est annulé : il ne compte pas
            ->whereBetween('pointages.date_cours', [$debut->toDateString(), $fin->toDateString()])
            ->orderBy('pointages.date_cours')
            ->get(['pointages.id', 'pointages.date_cours', 'affectations.heure_debut', 'affectations.heure_fin']);

        try {
            return DB::transaction(function () use ($professeur, $mois, $taux, $pointages) {
                $facture = Facture::create([
                    'professeur_id' => $professeur->id,
                    'mois' => $mois,
                    'total_heures' => 0,
                    'taux_horaire' => $taux,
                    'montant' => 0,
                ]);

                $totalHeures = 0;
                $totalMontant = 0;

                foreach ($pointages as $p) {
                    // Carbon 3 : diffInMinutes est signé (et renvoie un float), toujours début → fin.
                    $minutes = (int) round(Carbon::parse($p->heure_debut)->diffInMinutes(Carbon::parse($p->heure_fin)));
                    $heures = $minutes / 60;

                    // Montant en FCFA entiers, calculé sur les minutes pour éviter l'arrondi des heures.
                    $montantLigne = (int) round($minutes * $taux / 60);

                    $facture->lignes()->create([
                        'pointage_id' => $p->id,
                        'date_cours' => $p->date_cours,
                        'duree_heures' => $heures,
                        'montant' => $montantLigne,
                    ]);

                    $totalHeures += $heures;
                    $totalMontant += $montantLigne;
                }

                $facture->update([
                    'total_heures' => $totalHeures,
                    // Somme des montants de ligne (entiers) : les lignes retombent toujours sur le total.
                    'montant' => $totalMontant,
                ]);

                return $facture->load('lignes');
            });
        } catch (UniqueConstraintViolationException) {
            // Deux générations simultanées du même mois : l'index unique partiel bloque la seconde.
            throw $this->dejaFacture($mois);
        }
    }

    private function dejaFacture(string $mois): Error
    {
        return new Error("La facture de {$mois} existe déjà pour ce professeur. Supprimez-la pour la régénérer.");
    }
}
