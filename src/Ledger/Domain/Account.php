<?php

declare(strict_types=1);

namespace App\Ledger\Domain;

use App\Ledger\Domain\Exception\InsufficientFunds;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Exception\CurrencyMismatch;
use App\Shared\Domain\Money;

/**
 * An account in one currency. Its balance is the sum of its postings; the stored copy is a
 * projection kept in step under a row lock, and `ledger:reconcile` recomputes it from scratch.
 */
final class Account
{
    private function __construct(
        public readonly AccountId $id,
        public readonly AccountType $type,
        public readonly Currency $currency,
        public readonly ?string $owner,
        private Money $balance,
    ) {}

    public static function open(AccountId $id, AccountType $type, Currency $currency, ?string $owner = null): self
    {
        return new self($id, $type, $currency, $owner, Money::zero($currency));
    }

    public static function restore(AccountId $id, AccountType $type, Currency $currency, ?string $owner, Money $balance): self
    {
        return new self($id, $type, $currency, $owner, $balance);
    }

    public function balance(): Money
    {
        return $this->balance;
    }

    /**
     * Applies one posting and returns the balance after it.
     *
     * @throws InsufficientFunds
     */
    public function post(Money $amount): Money
    {
        if (!$amount->currency->equals($this->currency)) {
            throw new CurrencyMismatch($this->currency, $amount->currency);
        }

        $balance = $this->balance->plus($amount);

        if ($balance->isNegative() && !$this->type->allowsNegativeBalance()) {
            throw new InsufficientFunds($this->id, $this->balance, $amount->negated());
        }

        return $this->balance = $balance;
    }
}
