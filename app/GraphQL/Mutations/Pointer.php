<?php

namespace App\GraphQL\Mutations;

use App\Services\PointageService;

final class Pointer
{
    public function __construct(private PointageService $service) {}

    public function __invoke(mixed $root, array $args)
    {
        return $this->service->pointer((int) $args['affectation_id']);
    }
}