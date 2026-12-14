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
        // Refus de supprimer une classe qui a encore des affectations actives
        // (affectations() ignore les affectations supprimées).
        static::deleting(function (Classe $classe) {
            if ($classe->affectations()->exists()) {
                throw new Error('Impossible de supprimer cette classe : elle a encore des affectations actives.');
            }
        });
    }

    public function affectations(): HasMany
    {
        return $this->hasMany(Affectation::class);
    }
}
