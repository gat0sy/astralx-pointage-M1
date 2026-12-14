<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pointage extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['affectation_id', 'date_cours', 'pointe_at', 'statut', 'motif_refus'];

    protected function casts(): array
    {
        return ['date_cours' => 'date', 'pointe_at' => 'datetime'];
    }

    public function affectation(): BelongsTo
    {
        return $this->belongsTo(Affectation::class)->withTrashed();
    }
}