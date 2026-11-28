<?php

declare(strict_types=1);

namespace App\Ledger\Domain\Exception;

use App\Shared\Domain\AccountId;
use App\Shared\Domain\Exception\NotFound;
use DomainException;

final class AccountNotFound extends DomainException implements NotFound
{
    public function __construct(AccountId $id)
    {
        parent::__construct(sprintf('Account %s does not exist.', $id->value));
    }
}
