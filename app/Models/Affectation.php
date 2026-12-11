<?php

namespace App\Models;

use Database\Factories\AffectationFactory;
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
