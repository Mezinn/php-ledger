<?php

declare(strict_types=1);

namespace App\Rates\Domain\Exception;

use App\Shared\Domain\Currency;
use App\Shared\Domain\Exception\NotFound;
use DomainException;

final class RateNotAvailable extends DomainException implements NotFound
{
    public function __construct(Currency $base, Currency $quote)
    {
        parent::__construct(sprintf('No quotes connect %s to %s.', $base->code, $quote->code));
    }
}
