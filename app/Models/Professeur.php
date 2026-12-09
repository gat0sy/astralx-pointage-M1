<?php

namespace App\Models;

use Database\Factories\ProfesseurFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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
}
