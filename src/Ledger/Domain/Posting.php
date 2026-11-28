<?php

declare(strict_types=1);

namespace App\Ledger\Domain;

use App\Shared\Domain\AccountId;
use App\Shared\Domain\Money;

/**
 * A leg as it was booked, with the account's balance right after it.
 */
final readonly class Posting
{
    public function __construct(
        public AccountId $account,
        public Money $amount,
        public Money $balanceAfter,
    ) {}
}
