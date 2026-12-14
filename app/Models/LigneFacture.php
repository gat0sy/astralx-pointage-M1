<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une ligne par pointage accepté, figée à la génération de la facture.
 * Pas encore de relation pointage() : le modèle Pointage (développeur C) n'est pas sur main.
 */
class LigneFacture extends Model
{
    use SoftDeletes;

    protected $table = 'lignes_facture';

    protected $fillable = ['facture_id', 'pointage_id', 'date_cours', 'duree_heures', 'montant'];

    protected function casts(): array
    {
        return ['date_cours' => 'date', 'duree_heures' => 'float', 'montant' => 'integer'];
    }
}
