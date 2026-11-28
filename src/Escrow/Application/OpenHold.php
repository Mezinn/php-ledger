<?php

declare(strict_types=1);

namespace App\Escrow\Application;

use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;

final readonly class OpenHold
{
    public function __construct(
        public IdempotencyKey $idempotencyKey,
        public string $deal,
        public AccountId $seller,
        public AccountId $buyer,
        public string $amount,
        public string $fee = '0',
    ) {}
}
