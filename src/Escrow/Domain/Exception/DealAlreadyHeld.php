<?php

declare(strict_types=1);

namespace App\Escrow\Domain\Exception;

use App\Shared\Domain\Exception\Conflict;
use DomainException;

final class DealAlreadyHeld extends DomainException implements Conflict
{
    public function __construct(string $deal)
    {
        parent::__construct(sprintf('Deal "%s" already has a hold.', $deal));
    }
}
