<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

final readonly class RecordedTrade
{
    public function __construct(
        public TradeView $trade,
        public bool $replayed,
    ) {}
}
