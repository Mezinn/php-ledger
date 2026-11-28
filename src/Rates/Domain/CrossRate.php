<?php

declare(strict_types=1);

namespace App\Rates\Domain;

/**
 * A rate between any two currencies and the quotes it was derived from.
 */
final readonly class CrossRate
{
    /**
     * @param list<string> $path currency codes from base to quote, e.g. BTC, USDT, EUR, PLN
     */
    public function __construct(
        public ExchangeRate $rate,
        public array $path,
    ) {}
}
