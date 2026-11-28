<?php

declare(strict_types=1);

namespace App\Rates\Domain;

use App\Rates\Domain\Exception\RateNotAvailable;
use App\Shared\Domain\Currency;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use LogicException;

/**
 * Derives the rate between two currencies from the quotes there are.
 *
 * The quotes form a graph with an edge per quote, usable in both directions. The calculator takes
 * the shortest path (fewest conversions, so the least error and the fewest stale inputs) and
 * multiplies the rates along it. Going against a quote's direction uses its inverse, computed
 * with guard digits; the product is rounded once, at the end, to ExchangeRate::SCALE places.
 * Neighbours are visited in code order, so the same quotes always give the same path.
 *
 * The derived rate is as old as its oldest input.
 */
final readonly class CrossRateCalculator
{
    private const int GUARD_DIGITS = 12;

    public function __construct(
        private int $maxHops = 3,
    ) {}

    /**
     * @param list<ExchangeRate> $quotes
     *
     * @throws RateNotAvailable
     */
    public function rate(Currency $base, Currency $quote, array $quotes, DateTimeImmutable $now): CrossRate
    {
        if ($base->code === $quote->code) {
            return new CrossRate(ExchangeRate::derived($base, $quote, BigDecimal::one(), $now), [$base->code]);
        }

        $edges = self::edges($quotes);
        $path = $this->shortestPath($base->code, $quote->code, $edges);

        if ($path === null) {
            throw new RateNotAvailable($base, $quote);
        }

        $rate = BigDecimal::one();
        $asOf = $now;

        $from = $path[0];

        foreach (array_slice($path, 1) as $to) {
            [$legRate, $legAsOf] = $edges[$from][$to] ?? throw new LogicException('The path follows an edge that does not exist.');
            $rate = $rate->multipliedBy($legRate);
            $asOf = min($asOf, $legAsOf);
            $from = $to;
        }

        return new CrossRate(
            ExchangeRate::derived($base, $quote, $rate->toScale(ExchangeRate::SCALE, RoundingMode::HalfEven), $asOf),
            $path,
        );
    }

    /**
     * @param list<ExchangeRate> $quotes
     *
     * @return array<string, array<string, array{BigDecimal, DateTimeImmutable}>> from => to => [rate, as of]
     */
    private static function edges(array $quotes): array
    {
        $edges = [];

        foreach ($quotes as $q) {
            $edges[$q->base->code][$q->quote->code] = [$q->rate, $q->asOf];
            $edges[$q->quote->code][$q->base->code] ??= [
                BigDecimal::one()->dividedBy($q->rate, ExchangeRate::SCALE + self::GUARD_DIGITS, RoundingMode::HalfEven),
                $q->asOf,
            ];
        }

        foreach ($edges as &$neighbours) {
            ksort($neighbours, SORT_STRING);
        }

        return $edges;
    }

    /**
     * Breadth-first search, at most maxHops conversions deep.
     *
     * @param array<string, array<string, mixed>> $edges
     *
     * @return non-empty-list<string>|null
     */
    private function shortestPath(string $from, string $to, array $edges): ?array
    {
        $previous = [$from => null];
        $frontier = [$from];

        for ($hop = 0; $hop < $this->maxHops && $frontier !== []; ++$hop) {
            $next = [];

            foreach ($frontier as $node) {
                foreach (array_keys($edges[$node] ?? []) as $neighbour) {
                    if (array_key_exists($neighbour, $previous)) {
                        continue;
                    }

                    $previous[$neighbour] = $node;

                    if ($neighbour === $to) {
                        return self::walkBack($previous, $to);
                    }

                    $next[] = $neighbour;
                }
            }

            $frontier = $next;
        }

        return null;
    }

    /**
     * @param array<string, string|null> $previous
     *
     * @return non-empty-list<string>
     */
    private static function walkBack(array $previous, string $to): array
    {
        $path = [$to];

        for ($node = $previous[$to] ?? null; $node !== null; $node = $previous[$node] ?? null) {
            $path[] = $node;
        }

        return array_reverse($path);
    }
}
