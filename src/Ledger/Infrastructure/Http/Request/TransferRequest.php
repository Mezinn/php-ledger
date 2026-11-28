<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class TransferRequest
{
    public function __construct(
        #[Assert\NotBlank, Assert\Uuid]
        public string $from,
        #[Assert\NotBlank, Assert\Uuid]
        public string $to,
        #[Assert\NotBlank]
        public string $amount,
        public ?string $fee = null,
        public ?string $reference = null,
    ) {}
}
