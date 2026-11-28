<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Shared\Domain\Currency;
use Brick\Math\BigDecimal;

/**
 * Current prices, for valuing what's held and for reporting in another currency.
 */
interface Prices
{
    /**
     * How many units of the quote one unit of the base is worth now; null when no rate connects them.
     */
    public function price(Currency $base, Currency $quote): ?BigDecimal;
}
