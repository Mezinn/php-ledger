<?php

declare(strict_types=1);

namespace App\Escrow\Infrastructure\Http;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ResolveRequest
{
    public function __construct(
        #[Assert\Choice(choices: ['buyer', 'seller'])]
        public string $winner,
    ) {}
}
