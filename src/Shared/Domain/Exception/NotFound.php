<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

use Throwable;

/**
 * Something the request refers to doesn't exist. The HTTP layer answers 404.
 */
interface NotFound extends Throwable {}
