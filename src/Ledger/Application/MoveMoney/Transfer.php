<?php

declare(strict_types=1);

namespace App\Ledger\Application\MoveMoney;

use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;

/**
 * From one wallet to another in the same currency. The fee, if any, is paid by the sender on top.
 */
final readonly class Transfer
{
    public function __construct(
        public IdempotencyKey $idempotencyKey,
        public AccountId $from,
        public AccountId $to,
        public string $amount,
        public ?string $fee = null,
        public ?string $reference = null,
    ) {}
}
