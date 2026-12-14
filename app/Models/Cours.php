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
        // Refus de supprimer un cours qui a encore des affectations actives
        // (affectations() ignore les affectations supprimées).
        static::deleting(function (Cours $cours) {
            if ($cours->affectations()->exists()) {
                throw new Error('Impossible de supprimer ce cours : il a encore des affectations actives.');
            }
        });
    }

    public function affectations(): HasMany
    {
        return $this->hasMany(Affectation::class);
    }
}
