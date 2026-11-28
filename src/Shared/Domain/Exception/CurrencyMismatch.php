<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

use App\Shared\Domain\Currency;
use DomainException;

final class CurrencyMismatch extends DomainException implements RuleViolation
{
    public function __construct(Currency $expected, Currency $actual)
    {
        parent::__construct(sprintf('Expected an amount in %s, got %s.', $expected->code, $actual->code));
    }
}
