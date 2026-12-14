<?php

namespace App\Models;

use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Facture mensuelle figée à la génération (voir FacturationService).
 * Pour regénérer un mois : supprimer (logiquement) la facture, puis regénérer.
 */
class Facture extends Model
{
    use SoftDeletes;

    protected $fillable = ['professeur_id', 'mois', 'total_heures', 'taux_horaire', 'montant'];

    protected function casts(): array
    {
        return ['total_heures' => 'float', 'taux_horaire' => 'float', 'montant' => 'integer'];
    }

    protected static function booted(): void
    {
        // Restaurer une facture alors qu'une autre existe pour le même mois heurterait
        // l'index unique partiel (professeur_id, mois) : message clair à la place.
        static::restoring(function (Facture $facture) {
            $autre = static::where('professeur_id', $facture->professeur_id)
                ->where('mois', $facture->mois)
                ->whereKeyNot($facture->getKey())
                ->exists();

            if ($autre) {
                throw new Error("Impossible de restaurer cette facture : une autre facture de {$facture->mois} existe déjà pour ce professeur. Supprimez-la d'abord.");
            }
        });
    }

    public function professeur(): BelongsTo
    {
        return $this->belongsTo(Professeur::class)->withTrashed();
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneFacture::class);
    }
}
