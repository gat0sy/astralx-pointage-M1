<?php

namespace App\Models;

use GraphQL\Error\Error;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Parametre extends Model
{
    use SoftDeletes;

    protected $fillable = ['cle', 'valeur', 'description'];

    /**
     * Clés dont la valeur doit être un nombre entier positif ou nul,
     * avec le message renvoyé si ce n'est pas le cas.
     */
    private const ENTIERS_POSITIFS = [
        'tolerance_minutes' => 'La tolérance doit être un nombre entier de minutes, positif ou nul.',
        'taux_horaire_defaut' => 'Le taux horaire par défaut doit être un nombre entier de FCFA, positif ou nul.',
    ];

    protected static function booted(): void
    {
        static::saving(function (Parametre $parametre) {
            $message = self::ENTIERS_POSITIFS[$parametre->cle] ?? null;

            if ($message !== null && ! ctype_digit((string) $parametre->valeur)) {
                throw new Error($message);
            }
        });
    }

    /**
     * Valeur d'un paramètre actif, ou $defaut si la clé n'existe pas.
     * Contrat utilisé par Pointage et Facturation : ne pas renommer.
     */
    public static function valeur(string $cle, mixed $defaut = null): mixed
    {
        return static::where('cle', $cle)->value('valeur') ?? $defaut;
    }
}
