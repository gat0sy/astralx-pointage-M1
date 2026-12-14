<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Affectation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'professeur_id',
        'cours_id',
        'classe_id',
        'jour_semaine',
        'heure_debut',
        'heure_fin',
        'date_debut',
        'date_fin',
    ];

    protected function casts(): array
    {
        return [
            'jour_semaine' => 'integer',
            'date_debut' => 'date',
            'date_fin' => 'date',
        ];
    }

    public function professeur(): BelongsTo
    {
        return $this->belongsTo(Professeur::class);
    }

    public function cours(): BelongsTo
    {
        return $this->belongsTo(Cours::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }
}
