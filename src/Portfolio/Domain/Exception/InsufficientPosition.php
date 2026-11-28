<?php

declare(strict_types=1);

namespace App\Portfolio\Domain\Exception;

use App\Portfolio\Domain\Trade;
use App\Shared\Domain\Exception\RuleViolation;
use App\Shared\Domain\Money;
use DomainException;

final class InsufficientPosition extends DomainException implements RuleViolation
{
    public function __construct(Trade $trade, Money $held, Money $needed)
    {
        parent::__construct(sprintf(
            'Selling %s %s needs %s with the fee, but the %s position holds %s. Short selling is not supported.',
            $trade->quantity->toDecimal(),
            $trade->quantity->currency->code,
            $needed->toDecimal(),
            $trade->pair(),
            $held->toDecimal(),
        ));
    }
}
