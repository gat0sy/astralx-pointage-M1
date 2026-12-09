<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Parametre extends Model
{
    use SoftDeletes;

    protected $fillable = ['cle', 'valeur', 'description'];

    /**
     * Valeur d'un paramètre actif, ou $defaut si la clé n'existe pas.
     * Contrat utilisé par Pointage et Facturation : ne pas renommer.
     */
    public static function valeur(string $cle, mixed $defaut = null): mixed
    {
        return static::where('cle', $cle)->value('valeur') ?? $defaut;
    }
}
