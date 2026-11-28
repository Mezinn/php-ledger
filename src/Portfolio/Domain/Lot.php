<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

use App\Shared\Domain\Money;

/**
 * What's left of one buy: a quantity of the asset and what it cost, fees included.
 */
final readonly class Lot
{
    public function __construct(
        public Money $quantity,
        public Money $cost,
    ) {}
}
