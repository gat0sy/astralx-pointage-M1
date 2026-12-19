<?php

namespace App\Models;

use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pointage extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['affectation_id', 'date_cours', 'pointe_at', 'statut', 'motif_refus'];

    protected function casts(): array
    {
        return ['date_cours' => 'date', 'pointe_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::restoring(fn (Pointage $pointage) => $pointage->verifierRestauration());
    }

    /**
     * Un pointage accepté n'est restaurable que s'il correspond encore à son affectation :
     * sinon, supprimer le pointage, modifier l'affectation puis restaurer le pointage
     * contournerait le verrou des affectations pointées. Un refus n'a aucun effet : il passe.
     */
    private function verifierRestauration(): void
    {
        if ($this->statut !== 'ACCEPTE') {
            return;
        }

        $affectation = $this->affectation()->first();
        $date = $this->date_cours->toDateString();
        $modifiee = $affectation->seance_modifiee_at?->gte($this->deleted_at) ?? false;

        // Jour et heure ne sont revérifiés que si l'affectation a changé : sinon ils étaient bons
        // au moment du pointage, même si la tolérance du Paramétrage a été réduite depuis.
        $probleme = match (true) {
            $modifiee && $this->date_cours->dayOfWeekIso !== $affectation->jour_semaine
                => "l'affectation n'a plus lieu ce jour de la semaine",
            $modifiee && ! $this->dansLaPlage($affectation)
                => "l'heure du pointage n'est plus dans la plage autorisée pour ce cours",
            $date < $affectation->date_debut->toDateString() || $date > $affectation->date_fin->toDateString()
                => "sa date est en dehors de la période de l'affectation",
            $modifiee
                => "son affectation a été modifiée depuis qu'il a été supprimé",
            static::accepteSurLeCreneauDe($affectation, $date)->exists()
                => 'ce professeur a un autre pointage accepté ce jour-là, sur le même créneau ou un créneau qui le chevauche',
            default => null,
        };

        if ($probleme) {
            throw new Error("Impossible de restaurer ce pointage : {$probleme}.");
        }
    }

    private function dansLaPlage(Affectation $affectation): bool
    {
        $tolerance = (int) Parametre::valeur('tolerance_minutes', 30);
        $debut = $this->date_cours->copy()->setTimeFromTimeString($affectation->heure_debut);

        return $this->pointe_at->between($debut->copy()->subMinutes($tolerance), $debut->copy()->addMinutes($tolerance));
    }

    /**
     * Pointages acceptés du même professeur, à cette date, sur un créneau qui chevauche celui de
     * l'affectation, même si leur affectation a été supprimée depuis : sinon, supprimer puis
     * recréer une affectation déjà pointée ferait facturer deux fois la même séance.
     */
    public function scopeAccepteSurLeCreneauDe(Builder $query, Affectation $affectation, string $date): void
    {
        $query->where('statut', 'ACCEPTE')
            ->whereDate('date_cours', $date)
            ->whereHas('affectation', fn ($q) => $q->withTrashed()
                ->where('professeur_id', $affectation->professeur_id)
                ->where('heure_debut', '<', $affectation->heure_fin)
                ->where('heure_fin', '>', $affectation->heure_debut));
    }

    public function affectation(): BelongsTo
    {
        return $this->belongsTo(Affectation::class)->withTrashed();
    }
}