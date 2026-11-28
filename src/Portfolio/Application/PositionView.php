<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Shared\Domain\Money;
use Brick\Math\BigDecimal;

final readonly class PositionView
{
    public function __construct(
        public string $pair,
        public Money $quantity,
        public Money $costBasis,
        public Money $realised,
        public Money $fees,
        public ?BigDecimal $price,
        public ?Money $marketValue,
        public ?Money $unrealised,
    ) {}
}
