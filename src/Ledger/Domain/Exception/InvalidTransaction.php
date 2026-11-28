<?php

declare(strict_types=1);

namespace App\Ledger\Domain\Exception;

use App\Shared\Domain\AccountId;
use App\Shared\Domain\Exception\RuleViolation;
use App\Shared\Domain\Money;
use DomainException;

final class InvalidTransaction extends DomainException implements RuleViolation
{
    public static function tooFewEntries(): self
    {
        return new self('A transaction needs at least two entries.');
    }

    public static function zeroAmount(AccountId $account): self
    {
        return new self(sprintf('The entry for account %s is zero.', $account->value));
    }

    public static function accountTwice(AccountId $account): self
    {
        return new self(sprintf('Account %s appears twice in one transaction.', $account->value));
    }

    public static function accountNotLoaded(AccountId $account): self
    {
        return new self(sprintf('Account %s was not locked for this transaction.', $account->value));
    }

    public static function badKind(string $kind): self
    {
        return new self(sprintf('"%s" is not a transaction kind.', $kind));
    }

    public static function notAWallet(AccountId $account): self
    {
        return new self(sprintf('Account %s is a system account; only wallets take deposits, withdrawals and transfers.', $account->value));
    }

    public static function notPositive(Money $amount): self
    {
        return new self(sprintf('The amount must be positive, got %s %s.', $amount->toDecimal(), $amount->currency->code));
    }

    public static function negativeFee(): self
    {
        return new self('A fee cannot be negative.');
    }
}
