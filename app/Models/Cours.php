<?php

namespace App\Models;

use Database\Factories\CoursFactory;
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

    public function affectations(): HasMany
    {
        return $this->hasMany(Affectation::class);
    }
}
