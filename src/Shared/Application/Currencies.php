<?php

declare(strict_types=1);

namespace App\Shared\Application;

use App\Shared\Domain\Currency;
use App\Shared\Domain\Exception\UnknownCurrency;

interface Currencies
{
    /**
     * @throws UnknownCurrency
     */
    public function get(string $code): Currency;
}
