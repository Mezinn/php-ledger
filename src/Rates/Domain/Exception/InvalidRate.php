<?php

declare(strict_types=1);

namespace App\Rates\Domain\Exception;

use App\Shared\Domain\Currency;
use App\Shared\Domain\Exception\RuleViolation;
use DomainException;

final class InvalidRate extends DomainException implements RuleViolation
{
    public static function sameCurrency(Currency $currency): self
    {
        return new self(sprintf('A rate needs two different currencies, got %s twice.', $currency->code));
    }

    public static function notPositive(): self
    {
        return new self('A rate must be positive.');
    }

    public static function tooPrecise(): self
    {
        return new self('A rate has at most 18 decimal places.');
    }

    public static function notANumber(string $rate): self
    {
        return new self(sprintf('"%s" is not a decimal number.', $rate));
    }
}
