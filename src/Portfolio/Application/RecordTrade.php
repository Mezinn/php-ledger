<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Shared\Domain\IdempotencyKey;
use DateTimeImmutable;

final readonly class RecordTrade
{
    /**
     * @param string|null $feeCurrency defaults to the quote currency
     * @param DateTimeImmutable|null $executedAt defaults to now
     */
    public function __construct(
        public IdempotencyKey $idempotencyKey,
        public string $portfolio,
        public string $side,
        public string $asset,
        public string $quote,
        public string $quantity,
        public string $total,
        public string $fee = '0',
        public ?string $feeCurrency = null,
        public ?DateTimeImmutable $executedAt = null,
    ) {}
}
