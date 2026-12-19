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

    /** @var list<string> Rempli seulement par une restauration, jamais enregistré. */
    public array $affectationsNonRestaurees = [];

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

        // Supprimer un professeur supprime aussi ses affectations actives. Elles sont marquées
        // pour que la restauration ne ramène qu'elles, pas celles supprimées avant.
        static::deleting(function (Professeur $professeur) {
            $professeur->affectations()->update(['supprimee_avec_professeur' => true, 'deleted_at' => now()]);
        });

        static::restored(fn (Professeur $professeur) => $professeur->restaurerAffectations());
    }

    /**
     * Restaure les affectations supprimées avec le professeur. Celles qui ne peuvent plus
     * l'être (créneau repris, cours ou classe supprimés) restent supprimées et sont signalées.
     */
    private function restaurerAffectations(): void
    {
        $this->affectationsNonRestaurees = [];

        foreach ($this->affectations()->onlyTrashed()->where('supprimee_avec_professeur', true)->orderBy('id')->get() as $affectation) {
            try {
                $affectation->restore();
            } catch (Error $e) {
                $this->affectationsNonRestaurees[] = "{$affectation->libelle()} : {$e->getMessage()}";
            }
        }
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
