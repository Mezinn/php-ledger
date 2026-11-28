<?php

declare(strict_types=1);

namespace App\Ledger\Application\MoveMoney;

use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;

final readonly class Withdraw
{
    public function __construct(
        public IdempotencyKey $idempotencyKey,
        public AccountId $account,
        public string $amount,
        public ?string $reference = null,
    ) {}
}
