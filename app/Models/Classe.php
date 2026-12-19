<?php

namespace App\Models;

use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Classe extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'classes';
    protected $fillable = ['code', 'libelle', 'niveau'];

    protected static function booted(): void
    {
        // Message clair à la modification, au lieu de l'erreur de l'index unique partiel.
        // (À la création, la règle unique de CreateClasseInput s'en charge.)
        static::updating(function (Classe $classe) {
            if ($classe->isDirty('code')
                && static::where('code', $classe->code)->whereKeyNot($classe->getKey())->exists()) {
                throw new Error('Ce code est déjà utilisé par une autre classe.');
            }
        });

        // Refus de supprimer une classe qui a encore des affectations actives
        // (affectations() ignore les affectations supprimées).
        static::deleting(function (Classe $classe) {
            if ($actives = Affectation::resumerActives($classe->affectations())) {
                throw new Error("Impossible de supprimer cette classe : elle a encore {$actives}");
            }
        });
    }

    public function affectations(): HasMany
    {
        return $this->hasMany(Affectation::class);
    }
}
