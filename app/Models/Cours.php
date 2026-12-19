<?php

namespace App\Models;

use Database\Factories\CoursFactory;
use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cours extends Model
{
    /** @use HasFactory<CoursFactory> */
    use HasFactory, SoftDeletes;

    // Laravel devine mal le pluriel de « cours » : table déclarée explicitement.
    protected $table = 'cours';

    protected $fillable = [
        'code',
        'intitule',
    ];

    protected static function booted(): void
    {
        // Message clair à la modification, au lieu de l'erreur de l'index unique partiel.
        // (À la création, la règle unique de CreateCoursInput s'en charge.)
        static::updating(function (Cours $cours) {
            if ($cours->isDirty('code')
                && static::where('code', $cours->code)->whereKeyNot($cours->getKey())->exists()) {
                throw new Error('Ce code est déjà utilisé par un autre cours.');
            }
        });

        // Refus de supprimer un cours qui a encore des affectations actives
        // (affectations() ignore les affectations supprimées).
        static::deleting(function (Cours $cours) {
            if ($actives = Affectation::resumerActives($cours->affectations())) {
                throw new Error("Impossible de supprimer ce cours : il a encore {$actives}");
            }
        });
    }

    public function affectations(): HasMany
    {
        return $this->hasMany(Affectation::class);
    }
}
