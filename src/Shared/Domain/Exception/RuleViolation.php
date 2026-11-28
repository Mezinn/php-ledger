<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

use Throwable;

/**
 * The request breaks a business rule: not enough funds, an unbalanced transaction, a bad amount.
 * The HTTP layer answers 422.
 */
interface RuleViolation extends Throwable {}
