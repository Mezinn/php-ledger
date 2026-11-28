<?php

declare(strict_types=1);

namespace App\Escrow\Domain\Exception;

use App\Escrow\Domain\HoldId;
use App\Shared\Domain\Exception\NotFound;
use DomainException;

final class HoldNotFound extends DomainException implements NotFound
{
    public function __construct(HoldId $id)
    {
        parent::__construct(sprintf('Hold %s does not exist.', $id->value));
    }
}
