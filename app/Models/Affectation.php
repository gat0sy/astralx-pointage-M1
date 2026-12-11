<?php

namespace App\Models;

use Database\Factories\AffectationFactory;
use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        return ['jour_semaine' => 'integer', 'date_debut' => 'date', 'date_fin' => 'date'];
    }

    protected static function booted(): void
    {
        // saving : vérifié à la création, à la modification et à la restauration,
        // y compris via @create / @update.
        static::saving(fn (Affectation $a) => $a->verifierCreneau());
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
}
