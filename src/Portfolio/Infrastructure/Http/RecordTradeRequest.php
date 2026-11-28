<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http;

use DateTimeInterface;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RecordTradeRequest
{
    public function __construct(
        #[Assert\Choice(choices: ['buy', 'sell'])]
        public string $side,
        #[Assert\NotBlank]
        public string $asset,
        #[Assert\NotBlank]
        public string $quote,
        #[Assert\NotBlank]
        public string $quantity,
        #[Assert\NotBlank]
        public string $total,
        #[Assert\NotBlank]
        public string $fee = '0',
        public ?string $fee_currency = null,
        #[Assert\DateTime(format: DateTimeInterface::RFC3339)]
        public ?string $executed_at = null,
    ) {}
}
