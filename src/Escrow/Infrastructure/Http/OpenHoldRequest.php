<?php

declare(strict_types=1);

namespace App\Escrow\Infrastructure\Http;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class OpenHoldRequest
{
    public function __construct(
        #[Assert\NotBlank]
        public string $deal,
        #[Assert\NotBlank, Assert\Uuid]
        public string $seller,
        #[Assert\NotBlank, Assert\Uuid]
        public string $buyer,
        #[Assert\NotBlank]
        public string $amount,
        #[Assert\NotBlank]
        public string $fee = '0',
    ) {}
}
