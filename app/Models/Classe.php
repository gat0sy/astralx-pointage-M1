<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Classe extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'libelle',
        'niveau',
    ];
    public function affectations(): HasMany
{
    return $this->hasMany(Affectation::class);
}
}
