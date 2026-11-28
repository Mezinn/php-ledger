<?php

declare(strict_types=1);

namespace App\Rates\Domain;

use App\Rates\Domain\Exception\InvalidRate;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Exception\CurrencyMismatch;
use App\Shared\Domain\Money;
use Brick\Math\BigDecimal;
use DateTimeImmutable;

/**
 * How many units of the quote currency one unit of the base currency is worth: BTC/USDT 64000.5.
 */
final readonly class ExchangeRate
{
    /** Decimal places a stored or derived rate keeps. */
    public const int SCALE = 18;

    private function __construct(
        public Currency $base,
        public Currency $quote,
        public BigDecimal $rate,
        public DateTimeImmutable $asOf,
    ) {}

    public static function of(Currency $base, Currency $quote, BigDecimal $rate, DateTimeImmutable $asOf): self
    {
        if ($base->code === $quote->code) {
            throw InvalidRate::sameCurrency($base);
        }

        if (!$rate->isPositive()) {
            throw InvalidRate::notPositive();
        }

        if ($rate->getScale() > self::SCALE) {
            throw InvalidRate::tooPrecise();
        }

        return new self($base, $quote, $rate, $asOf);
    }

    /**
     * Built by the calculator, which has already rounded the rate to SCALE.
     */
    public static function derived(Currency $base, Currency $quote, BigDecimal $rate, DateTimeImmutable $asOf): self
    {
        return new self($base, $quote, $rate, $asOf);
    }

    /**
     * Converts an amount in the base currency to the quote currency, rounded half to even.
     */
    public function convert(Money $amount): Money
    {
        if (!$amount->currency->equals($this->base)) {
            throw new CurrencyMismatch($this->base, $amount->currency);
        }

        return $amount->convertedAt($this->rate, $this->quote);
    }
}
