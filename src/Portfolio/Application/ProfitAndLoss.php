<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Shared\Domain\Money;

final readonly class ProfitAndLoss
{
    /**
     * @param list<PositionView> $positions
     * @param Money|null $realised all positions in the reporting currency; null without one or without the rates for it
     * @param list<string> $missingRates pairs that had no rate, so values depending on them are null
     */
    public function __construct(
        public string $portfolio,
        public array $positions,
        public ?Money $realised,
        public ?Money $unrealised,
        public ?Money $fees,
        public array $missingRates,
    ) {}
}
