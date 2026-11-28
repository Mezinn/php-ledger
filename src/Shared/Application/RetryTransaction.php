<?php

declare(strict_types=1);

namespace App\Shared\Application;

use RuntimeException;

/**
 * Thrown inside a unit of work when it lost a race it can only resolve by starting over,
 * e.g. a concurrent request with the same idempotency key committed first.
 */
final class RetryTransaction extends RuntimeException {}
