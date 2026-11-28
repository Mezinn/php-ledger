<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

use App\Shared\Domain\IdempotencyKey;
use DomainException;

final class IdempotencyKeyReused extends DomainException implements Conflict
{
    public function __construct(IdempotencyKey $key)
    {
        parent::__construct(sprintf('Idempotency key "%s" was already used for a different request.', $key->value));
    }
}
