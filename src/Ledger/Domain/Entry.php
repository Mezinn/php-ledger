<?php

declare(strict_types=1);

namespace App\Ledger\Domain;

use App\Shared\Domain\AccountId;
use App\Shared\Domain\Money;

/**
 * One requested leg of a transaction: a positive amount adds to the account, a negative one takes from it.
 */
final readonly class Entry
{
    public function __construct(
        public AccountId $account,
        public Money $amount,
    ) {}

    /**
     * The account receives the amount.
     */
    public static function to(AccountId $account, Money $amount): self
    {
        return new self($account, $amount);
    }

    /**
     * The account gives the amount.
     */
    public static function from(AccountId $account, Money $amount): self
    {
        return new self($account, $amount->negated());
    }
}
