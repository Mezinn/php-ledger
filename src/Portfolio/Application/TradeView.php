<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\Trade;
use App\Shared\Domain\Money;
use DateTimeImmutable;

final readonly class TradeView
{
    public function __construct(
        public string $id,
        public string $portfolio,
        public string $side,
        public Money $quantity,
        public Money $total,
        public Money $fee,
        public DateTimeImmutable $executedAt,
    ) {}

    public static function of(Trade $trade): self
    {
        return new self(
            $trade->id->value,
            $trade->portfolio,
            $trade->side->value,
            $trade->quantity,
            $trade->total,
            $trade->fee,
            $trade->executedAt,
        );
    }
}
