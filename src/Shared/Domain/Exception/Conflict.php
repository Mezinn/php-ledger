<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

use Throwable;

/**
 * The request is valid but clashes with the current state: a settled hold, a reused idempotency key.
 * The HTTP layer answers 409.
 */
interface Conflict extends Throwable {}
