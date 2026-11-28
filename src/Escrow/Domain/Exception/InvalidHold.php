<?php

declare(strict_types=1);

namespace App\Escrow\Domain\Exception;

use App\Shared\Domain\AccountId;
use App\Shared\Domain\Exception\RuleViolation;
use DomainException;

final class InvalidHold extends DomainException implements RuleViolation
{
    public static function badDealReference(string $deal): self
    {
        return new self(sprintf('"%s" is not a deal reference: 1 to 64 letters, digits and "_.:-".', $deal));
    }

    public static function sameParty(): self
    {
        return new self('The seller and the buyer must be different accounts.');
    }

    public static function amountNotPositive(): self
    {
        return new self('The amount of a hold must be positive.');
    }

    public static function feeOutOfRange(): self
    {
        return new self('The fee must be at least zero and less than the amount.');
    }

    public static function currencyMismatch(): self
    {
        return new self('The seller and the buyer must hold the same currency.');
    }

    public static function notAWallet(AccountId $account): self
    {
        return new self(sprintf('Account %s is not a customer wallet.', $account->value));
    }
}
