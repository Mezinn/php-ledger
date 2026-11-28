<?php

declare(strict_types=1);

namespace App\Rates\Application;

use App\Rates\Domain\CrossRate;
use App\Rates\Domain\CrossRateCalculator;
use App\Rates\Domain\Exception\RateNotAvailable;
use App\Rates\Domain\QuoteBook;
use App\Shared\Application\Currencies;
use Psr\Clock\ClockInterface;

final readonly class GetRateHandler
{
    public function __construct(
        private QuoteBook $quotes,
        private RateCache $cache,
        private Currencies $currencies,
        private ClockInterface $clock,
        private CrossRateCalculator $calculator = new CrossRateCalculator(),
    ) {}

    /**
     * @throws RateNotAvailable
     */
    public function __invoke(string $base, string $quote): CrossRate
    {
        $baseCurrency = $this->currencies->get($base);
        $quoteCurrency = $this->currencies->get($quote);

        return $this->cache->remember(
            $baseCurrency,
            $quoteCurrency,
            fn(): CrossRate => $this->calculator->rate($baseCurrency, $quoteCurrency, $this->quotes->all(), $this->clock->now()),
        );
    }
}
