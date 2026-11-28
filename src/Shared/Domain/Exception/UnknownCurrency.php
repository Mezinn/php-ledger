<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

use DomainException;

final class UnknownCurrency extends DomainException implements RuleViolation
{
    public function __construct(string $code)
    {
        parent::__construct(sprintf('Currency "%s" is not supported.', $code));
    }
}
