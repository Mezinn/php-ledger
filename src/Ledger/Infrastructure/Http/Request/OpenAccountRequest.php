<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class OpenAccountRequest
{
    public function __construct(
        #[Assert\NotBlank]
        public string $owner,
        #[Assert\NotBlank]
        public string $currency,
    ) {}
}
