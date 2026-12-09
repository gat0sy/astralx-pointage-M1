<?php declare(strict_types=1);

namespace App\GraphQL\Mutations;

final readonly class Ping
{
    /** @param  array{}  $args */
    public function __invoke(null $_, array $args): string
    {
        return 'pong';
    }
}
