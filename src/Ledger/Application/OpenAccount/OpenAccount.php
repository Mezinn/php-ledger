<?php

declare(strict_types=1);

namespace App\Ledger\Application\OpenAccount;

use App\Shared\Domain\IdempotencyKey;

final readonly class OpenAccount
{
    public function __construct(
        public IdempotencyKey $idempotencyKey,
        public string $owner,
        public string $currency,
    ) {}
}
