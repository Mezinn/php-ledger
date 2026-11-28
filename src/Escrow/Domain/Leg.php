<?php

declare(strict_types=1);

namespace App\Escrow\Domain;

use App\Shared\Domain\AccountId;
use App\Shared\Domain\Money;

/**
 * One side of a money movement the hold asks the ledger for: positive in, negative out.
 */
final readonly class Leg
{
    public function __construct(
        public AccountId $account,
        public Money $amount,
    ) {}
}
