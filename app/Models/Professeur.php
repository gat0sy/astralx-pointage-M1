<?php

namespace App\Models;

use Database\Factories\ProfesseurFactory;
use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Professeur extends Model
{
    /** @use HasFactory<ProfesseurFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['nom', 'prenom', 'email', 'telephone', 'specialite', 'taux_horaire'];

    protected function casts(): array
    {
        return ['taux_horaire' => 'float'];
    }

    protected static function booted(): void
    {
        // Message clair à la modification, au lieu de l'erreur de l'index unique partiel.
        // (À la création, la règle unique de CreateProfesseurInput s'en charge.)
        static::updating(function (Professeur $professeur) {
            if ($professeur->isDirty('email')
                && static::where('email', $professeur->email)->whereKeyNot($professeur->getKey())->exists()) {
                throw new Error('Cet email est déjà utilisé par un autre professeur.');
            }
        });

        // Même contrôle à la restauration : l'email a pu être repris depuis la suppression.
        static::restoring(function (Professeur $professeur) {
            if (static::where('email', $professeur->email)->exists()) {
                throw new Error('Impossible de restaurer ce professeur : son email est déjà utilisé par un autre professeur.');
            }
        });

        // Refus de supprimer un professeur qui a encore des affectations actives
        // (affectations() ignore les affectations supprimées).
        static::deleting(function (Professeur $professeur) {
            if ($professeur->affectations()->exists()) {
                throw new Error('Impossible de supprimer ce professeur : il a encore des affectations actives.');
            }
        });
    }

    public function affectations(): HasMany
    {
        return $this->hasMany(Affectation::class);
    }

    // Pas de garde de suppression pour les factures : elles restent lisibles via withTrashed().
    public function factures(): HasMany
    {
        return $this->hasMany(Facture::class);
    }
}
