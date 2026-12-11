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
}
