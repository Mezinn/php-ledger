<?php

declare(strict_types=1);

namespace App\Portfolio\Domain\Exception;

use App\Shared\Domain\Exception\RuleViolation;
use App\Shared\Domain\Money;
use DomainException;

final class InvalidTrade extends DomainException implements RuleViolation
{
    public static function badPortfolio(string $portfolio): self
    {
        return new self(sprintf('"%s" is not a portfolio id: 1 to 64 letters, digits and "_.:-".', $portfolio));
    }

    public static function sameCurrency(): self
    {
        return new self('A trade exchanges two different currencies.');
    }

    public static function notPositive(): self
    {
        return new self('The quantity and the total of a trade must be positive.');
    }

    public static function negativeFee(): self
    {
        return new self('A fee cannot be negative.');
    }

    public static function feeCurrency(Money $fee, Money $quantity, Money $total): self
    {
        return new self(sprintf(
            'The fee is in %s; it must be in %s or %s.',
            $fee->currency->code,
            $quantity->currency->code,
            $total->currency->code,
        ));
    }

    public static function feeTooLarge(): self
    {
        return new self('An asset fee must be less than the quantity bought.');
    }

    public static function badSide(string $side): self
    {
        return new self(sprintf('"%s" is not a side; use "buy" or "sell".', $side));
    }
}
