<?php

namespace App\Models;

use Database\Factories\AffectationFactory;
use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Affectation extends Model
{
    /** @use HasFactory<AffectationFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'professeur_id', 'cours_id', 'classe_id', 'jour_semaine',
        'heure_debut', 'heure_fin', 'date_debut', 'date_fin',
    ];

    protected function casts(): array
    {
        return ['jour_semaine' => 'integer', 'date_debut' => 'date', 'date_fin' => 'date', 'supprimee_avec_professeur' => 'boolean', 'seance_modifiee_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // saving : vérifié à la création, à la modification et à la restauration,
        // y compris via @create / @update.
        static::saving(function (Affectation $a) {
            $a->verifierChampsVerrouilles();
            $a->verifierCreneau();
        });

        static::restoring(function (Affectation $a) {
            $a->verifierParentsActifs();
            $a->supprimee_avec_professeur = false;
        });
    }

    /**
     * Une affectation déjà pointée est figée, sauf sa date de fin : la facturation lit
     * le professeur et les heures de l'affectation au moment de générer la facture.
     */
    private function verifierChampsVerrouilles(): void
    {
        if (! $this->exists) {
            return;
        }

        // Les heures sont comparées sur HH:MM : le client renvoie 08:00, la base contient 08:00:00.
        $heureModifiee = fn (string $champ) => substr($this->$champ, 0, 5) !== substr($this->getOriginal($champ), 0, 5);
        $verrouModifie = $this->isDirty(['professeur_id', 'cours_id', 'classe_id', 'jour_semaine', 'date_debut'])
            || $heureModifiee('heure_debut')
            || $heureModifiee('heure_fin');

        if (! $verrouModifie && ! $this->isDirty('date_fin')) {
            return;
        }

        $dernier = $this->dernierPointageAccepte()->first();

        if (! $dernier) {
            if ($verrouModifie) {
                $this->seance_modifiee_at = now(); // voir Pointage::verifierRestauration()
            }

            return;
        }

        if ($verrouModifie) {
            throw new Error('Cette affectation a déjà des pointages acceptés : seule la date de fin peut être modifiée. Pour changer le reste, terminez-la et créez-en une nouvelle à partir du lendemain.');
        }

        if ($this->date_fin->lt($dernier->date_cours)) {
            throw new Error("La date de fin ne peut pas être avant le dernier pointage accepté ({$dernier->date_cours->format('d/m/Y')}).");
        }
    }

    /** Une affectation active doit avoir un professeur, un cours et une classe actifs. */
    private function verifierParentsActifs(): void
    {
        $probleme = match (true) {
            $this->professeur()->first()->trashed() => 'son professeur est supprimé. Restaurez-le',
            $this->cours()->first()->trashed() => 'son cours est supprimé. Restaurez-le',
            $this->classe()->first()->trashed() => 'sa classe est supprimée. Restaurez-la',
            default => null,
        };

        if ($probleme) {
            throw new Error("Impossible de restaurer cette affectation : {$probleme} d'abord.");
        }
    }

    /**
     * « 6 affectations actives, pour 4 professeurs. Supprimez-les d'abord. », ou null s'il n'y en a pas.
     * Sert aux refus de suppression d'un cours ou d'une classe.
     */
    public static function resumerActives(HasMany $affectations): ?string
    {
        $professeurs = $affectations->pluck('professeur_id');
        $n = $professeurs->count();
        $p = $professeurs->unique()->count();

        return $n === 0 ? null
            : $n.($n > 1 ? ' affectations actives' : ' affectation active').', pour '.$p.($p > 1 ? ' professeurs' : ' professeur')
            .'. Supprimez-'.($n > 1 ? 'les' : 'la')." d'abord.";
    }

    /** « Algorithmique, mardi 08:00–10:00 » */
    public function libelle(): string
    {
        $jour = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'][$this->jour_semaine - 1];

        return "{$this->cours->intitule}, {$jour} ".substr($this->heure_debut, 0, 5).'–'.substr($this->heure_fin, 0, 5);
    }

    /**
     * Refuse un créneau incohérent ou qui chevauche une autre affectation active
     * du même professeur ou de la même classe (T10). Bornes strictes :
     * 08:00–10:00 puis 10:00–12:00 est accepté.
     */
    public function verifierCreneau(): void
    {
        // PostgreSQL renvoie 08:00:00, le client envoie 08:00 : on compare sur HH:MM.
        $debut = substr($this->heure_debut, 0, 5);
        $fin = substr($this->heure_fin, 0, 5);

        if ($fin <= $debut) {
            throw new Error("L'heure de fin doit être après l'heure de début.");
        }

        if ($this->date_fin->lt($this->date_debut)) {
            throw new Error('La date de fin doit être le jour de la date de début ou après.');
        }

        $conflit = static::query()
            ->where('jour_semaine', $this->jour_semaine)
            ->when($this->exists, fn ($q) => $q->whereKeyNot($this->getKey()))
            ->where(fn ($q) => $q->where('professeur_id', $this->professeur_id)
                ->orWhere('classe_id', $this->classe_id))
            ->where('heure_debut', '<', $fin)
            ->where('heure_fin', '>', $debut)
            ->whereDate('date_debut', '<=', $this->date_fin)
            ->whereDate('date_fin', '>=', $this->date_debut)
            ->first();

        if ($conflit) {
            $qui = $conflit->professeur_id == $this->professeur_id ? 'Ce professeur' : 'Cette classe';
            throw new Error("{$qui} a déjà un cours sur ce créneau (affectation n°{$conflit->id}).");
        }
    }

    // Relations en withTrashed() : une ancienne affectation garde son professeur,
    // son cours et sa classe même s'ils ont été supprimés depuis.

    public function professeur(): BelongsTo
    {
        return $this->belongsTo(Professeur::class)->withTrashed();
    }

    public function cours(): BelongsTo
    {
        return $this->belongsTo(Cours::class)->withTrashed();
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class)->withTrashed();
    }

    public function pointages(): HasMany
    {
        return $this->hasMany(Pointage::class);
    }

    public function dernierPointageAccepte(): HasOne
    {
        return $this->hasOne(Pointage::class)
            ->ofMany(['date_cours' => 'max', 'id' => 'max'], fn ($q) => $q->where('statut', 'ACCEPTE'));
    }
}
