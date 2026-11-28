<?php

declare(strict_types=1);

namespace App\Ledger\Application\History;

use App\Shared\Domain\Money;
use DateTimeImmutable;

final readonly class HistoryLine
{
    public function __construct(
        public int $sequence,
        public string $transactionId,
        public string $kind,
        public ?string $reference,
        public Money $amount,
        public Money $balanceAfter,
        public DateTimeImmutable $postedAt,
    ) {}
}
