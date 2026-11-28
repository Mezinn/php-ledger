<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

use App\Portfolio\Domain\Exception\InvalidTrade;
use App\Shared\Domain\Money;
use DateTimeImmutable;

/**
 * A fill: so much of an asset bought or sold for so much of a quote currency, as booked.
 *
 * The trade carries totals, not a unit price: "0.5 BTC for 32,000.25 USDT" is exact in minor
 * units, while a price times a quantity would need rounding before anything else happens.
 * The fee is charged in either the asset or the quote currency, as exchanges do.
 */
final readonly class Trade
{
    private function __construct(
        public TradeId $id,
        public string $portfolio,
        public Side $side,
        public Money $quantity,
        public Money $total,
        public Money $fee,
        public DateTimeImmutable $executedAt,
    ) {}

    public static function of(
        TradeId $id,
        string $portfolio,
        Side $side,
        Money $quantity,
        Money $total,
        Money $fee,
        DateTimeImmutable $executedAt,
    ): self {
        if (preg_match('/^[A-Za-z0-9_.:-]{1,64}$/', $portfolio) !== 1) {
            throw InvalidTrade::badPortfolio($portfolio);
        }

        if ($quantity->currency->code === $total->currency->code) {
            throw InvalidTrade::sameCurrency();
        }

        if (!$quantity->isPositive() || !$total->isPositive()) {
            throw InvalidTrade::notPositive();
        }

        if ($fee->isNegative()) {
            throw InvalidTrade::negativeFee();
        }

        $feeInAsset = $fee->currency->equals($quantity->currency);

        if (!$feeInAsset && !$fee->currency->equals($total->currency)) {
            throw InvalidTrade::feeCurrency($fee, $quantity, $total);
        }

        // A buy whose fee in the asset eats the whole fill leaves nothing to hold.
        if ($feeInAsset && $side === Side::Buy && !$fee->isLessThan($quantity)) {
            throw InvalidTrade::feeTooLarge();
        }

        return new self($id, $portfolio, $side, $quantity, $total, $fee, $executedAt);
    }

    public function feeIsInAsset(): bool
    {
        return $this->fee->currency->equals($this->quantity->currency);
    }

    public function pair(): string
    {
        return $this->quantity->currency->code . '/' . $this->total->currency->code;
    }
}
