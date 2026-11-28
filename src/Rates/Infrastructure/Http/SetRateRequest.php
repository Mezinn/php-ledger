<?php

declare(strict_types=1);

namespace App\Rates\Infrastructure\Http;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SetRateRequest
{
    public function __construct(
        #[Assert\NotBlank]
        public string $rate,
    ) {}
}
