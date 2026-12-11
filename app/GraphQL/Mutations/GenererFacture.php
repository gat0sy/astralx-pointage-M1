<?php declare(strict_types=1);

namespace App\GraphQL\Mutations;

use App\Models\Facture;
use App\Services\FacturationService;

final readonly class GenererFacture
{
    public function __construct(private FacturationService $service) {}

    /** @param  array{professeur_id: string, mois: string}  $args */
    public function __invoke(mixed $root, array $args): Facture
    {
        return $this->service->generer((int) $args['professeur_id'], $args['mois']);
    }
}
