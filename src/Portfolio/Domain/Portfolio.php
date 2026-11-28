<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

use App\Portfolio\Domain\Exception\InsufficientPosition;

/**
 * A trader's positions, rebuilt by replaying their trades in execution order.
 *
 * Replaying instead of storing running totals keeps one source of truth, the trades, and makes
 * the method easy to change or audit: the same trades always give the same result.
 */
final class Portfolio
{
    /** @var array<string, Position> by pair, e.g. "BTC/USDT" */
    private array $positions = [];

    /**
     * @param list<Trade> $trades in execution order
     *
     * @throws InsufficientPosition
     */
    public static function replay(array $trades): self
    {
        $portfolio = new self();

        foreach ($trades as $trade) {
            $portfolio->apply($trade);
        }

        return $portfolio;
    }

    /**
     * @throws InsufficientPosition
     */
    public function apply(Trade $trade): void
    {
        $position = $this->positions[$trade->pair()] ??= new Position($trade->quantity->currency, $trade->total->currency);
        $position->apply($trade);
    }

    /**
     * @return array<string, Position>
     */
    public function positions(): array
    {
        ksort($this->positions);

        return $this->positions;
    }
}
