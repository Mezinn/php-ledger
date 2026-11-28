<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure;

use App\Portfolio\Application\Prices;
use App\Rates\Application\GetRateHandler;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Exception\NotFound;
use Brick\Math\BigDecimal;

/**
 * Prices from the rates context, cross rates and Redis cache included.
 */
final readonly class RatesPrices implements Prices
{
    public function __construct(
        private GetRateHandler $rates,
    ) {}

    public function price(Currency $base, Currency $quote): ?BigDecimal
    {
        try {
            return ($this->rates)($base->code, $quote->code)->rate->rate;
        } catch (NotFound) {
            return null;
        }
    }
}
