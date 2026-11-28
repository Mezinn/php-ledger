<?php

declare(strict_types=1);

namespace App\Ledger\Application\MoveMoney;

use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;

/**
 * Money arrived from outside, e.g. a confirmed blockchain deposit or a bank transfer.
 */
final readonly class Deposit
{
    public function __construct(
        public IdempotencyKey $idempotencyKey,
        public AccountId $account,
        public string $amount,
        public ?string $reference = null,
    ) {}
}
