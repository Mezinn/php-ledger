<?php

declare(strict_types=1);

namespace App\Rates\Application;

use App\Rates\Domain\Exception\InvalidRate;
use App\Rates\Domain\ExchangeRate;
use App\Rates\Domain\QuoteBook;
use App\Shared\Application\Currencies;
use App\Shared\Application\TransactionRunner;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Psr\Clock\ClockInterface;

/**
 * Stores a direct quote. Setting the same quote twice leaves the same state, so this write is
 * idempotent by nature and takes no idempotency key.
 */
final readonly class SetRateHandler
{
    public function __construct(
        private TransactionRunner $transactions,
        private QuoteBook $quotes,
        private RateCache $cache,
        private Currencies $currencies,
        private ClockInterface $clock,
    ) {}

    public function __invoke(SetRate $command): ExchangeRate
    {
        if (preg_match('/^\d{1,20}(\.\d{1,18})?$/', $command->rate) !== 1) {
            throw InvalidRate::notANumber($command->rate);
        }

        try {
            $rate = BigDecimal::of($command->rate);
        } catch (MathException) {
            throw InvalidRate::notANumber($command->rate);
        }

        $quote = ExchangeRate::of(
            $this->currencies->get($command->base),
            $this->currencies->get($command->quote),
            $rate,
            $this->clock->now(),
        );

        $this->transactions->run(fn() => $this->quotes->save($quote));

        // Only after the commit: a reader that sees the new cache generation is then guaranteed
        // to read the new quote from the database too, so a stale rate can't be cached under it.
        $this->cache->invalidate();

        return $quote;
    }
}
