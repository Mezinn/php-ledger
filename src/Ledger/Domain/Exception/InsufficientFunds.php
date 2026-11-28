<?php

declare(strict_types=1);

namespace App\Ledger\Domain\Exception;

use App\Shared\Domain\AccountId;
use App\Shared\Domain\Exception\RuleViolation;
use App\Shared\Domain\Money;
use DomainException;

final class InsufficientFunds extends DomainException implements RuleViolation
{
    public function __construct(AccountId $account, Money $balance, Money $requested)
    {
        parent::__construct(sprintf(
            'Account %s has %s %s, %s %s requested.',
            $account->value,
            $balance->toDecimal(),
            $balance->currency->code,
            $requested->toDecimal(),
            $requested->currency->code,
        ));
    }
}
