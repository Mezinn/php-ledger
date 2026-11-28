<?php

declare(strict_types=1);

namespace App\Ledger\Domain\Exception;

use App\Shared\Domain\Exception\RuleViolation;
use App\Shared\Domain\Money;
use DomainException;

final class UnbalancedTransaction extends DomainException implements RuleViolation
{
    public function __construct(Money $imbalance)
    {
        parent::__construct(sprintf(
            'The postings in %s sum to %s instead of zero.',
            $imbalance->currency->code,
            $imbalance->toDecimal(),
        ));
    }
}
