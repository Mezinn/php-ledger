<?php

declare(strict_types=1);

namespace App\Ledger\Application\History;

final readonly class HistoryPage
{
    /**
     * @param list<HistoryLine> $lines newest first
     * @param int|null $nextBefore pass as `before` for the next page; null on the last page
     */
    public function __construct(
        public array $lines,
        public ?int $nextBefore,
    ) {}
}
