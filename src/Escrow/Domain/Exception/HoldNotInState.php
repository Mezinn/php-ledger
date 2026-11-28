<?php

declare(strict_types=1);

namespace App\Escrow\Domain\Exception;

use App\Escrow\Domain\HoldId;
use App\Escrow\Domain\HoldStatus;
use App\Shared\Domain\Exception\Conflict;
use DomainException;

final class HoldNotInState extends DomainException implements Conflict
{
    public function __construct(HoldId $id, HoldStatus $status, string $action)
    {
        parent::__construct(sprintf('Hold %s is %s, so it cannot be %s.', $id->value, $status->value, $action));
    }
}
