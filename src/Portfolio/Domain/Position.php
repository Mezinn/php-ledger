<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

use App\Portfolio\Domain\Exception\InsufficientPosition;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Holdings of one asset against one quote currency, costed first in, first out.
 *
 * Every buy adds a lot. A sell consumes lots from the oldest; a partly consumed lot gives up the
 * matching share of its cost, rounded half to even, and keeps exactly the rest. So no minor unit
 * of cost is ever lost or invented by rounding: the cost of everything sold plus the cost of what's
 * left always equals what was paid.
 *
 * Fees are part of the result, not a separate line that might be forgotten: a quote-currency fee is
 * added to a buy's cost or taken from a sale's proceeds; an asset fee reduces what a buy delivers
 * or adds to what a sale gives up. `fees` reports their total, valued at the trade's own price.
 */
final class Position
{
    /** @var list<Lot> oldest first */
    private array $lots = [];

    private Money $realised;

    private Money $fees;

    public function __construct(
        public readonly Currency $asset,
        public readonly Currency $quote,
    ) {
        $this->realised = Money::zero($quote);
        $this->fees = Money::zero($quote);
    }

    /**
     * @throws InsufficientPosition
     */
    public function apply(Trade $trade): void
    {
        $feeValue = $trade->feeIsInAsset()
            ? self::share($trade->total, $trade->fee, $trade->quantity)
            : $trade->fee;

        match ($trade->side) {
            Side::Buy => $this->buy($trade),
            Side::Sell => $this->sell($trade),
        };

        $this->fees = $this->fees->plus($feeValue);
    }

    public function quantity(): Money
    {
        return array_reduce($this->lots, static fn(Money $sum, Lot $lot): Money => $sum->plus($lot->quantity), Money::zero($this->asset));
    }

    /**
     * What the asset still held cost.
     */
    public function costBasis(): Money
    {
        return array_reduce($this->lots, static fn(Money $sum, Lot $lot): Money => $sum->plus($lot->cost), Money::zero($this->quote));
    }

    /**
     * Profit or loss locked in by sales, after fees.
     */
    public function realised(): Money
    {
        return $this->realised;
    }

    public function fees(): Money
    {
        return $this->fees;
    }

    /**
     * What the asset still held is worth at the given price, in the quote currency.
     */
    public function marketValue(BigDecimal $price): Money
    {
        return $this->quantity()->convertedAt($price, $this->quote);
    }

    /**
     * Profit or loss on paper: what the remaining lots are worth now minus what they cost.
     */
    public function unrealised(BigDecimal $price): Money
    {
        return $this->marketValue($price)->minus($this->costBasis());
    }

    /**
     * @return list<Lot>
     */
    public function lots(): array
    {
        return $this->lots;
    }

    private function buy(Trade $trade): void
    {
        $this->lots[] = $trade->feeIsInAsset()
            ? new Lot($trade->quantity->minus($trade->fee), $trade->total)
            : new Lot($trade->quantity, $trade->total->plus($trade->fee));
    }

    private function sell(Trade $trade): void
    {
        [$given, $proceeds] = $trade->feeIsInAsset()
            ? [$trade->quantity->plus($trade->fee), $trade->total]
            : [$trade->quantity, $trade->total->minus($trade->fee)];

        $held = $this->quantity();

        if ($held->isLessThan($given)) {
            throw new InsufficientPosition($trade, $held, $given);
        }

        $cost = Money::zero($this->quote);
        $needed = $given;

        while ($needed->isPositive()) {
            $lot = array_shift($this->lots) ?? throw new InsufficientPosition($trade, $held, $given);

            if ($lot->quantity->compareTo($needed) <= 0) {
                $cost = $cost->plus($lot->cost);
                $needed = $needed->minus($lot->quantity);

                continue;
            }

            $share = self::share($lot->cost, $needed, $lot->quantity);
            $cost = $cost->plus($share);
            array_unshift($this->lots, new Lot($lot->quantity->minus($needed), $lot->cost->minus($share)));
            $needed = Money::zero($this->asset);
        }

        $this->realised = $this->realised->plus($proceeds->minus($cost));
    }

    /**
     * amount × part ÷ whole, rounded half to even once, from exact integer arithmetic.
     */
    private static function share(Money $amount, Money $part, Money $whole): Money
    {
        return Money::ofMinor(
            $amount->minor->multipliedBy($part->minor)->dividedBy($whole->minor, RoundingMode::HalfEven),
            $amount->currency,
        );
    }
}
