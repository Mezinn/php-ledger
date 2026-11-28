<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\Exception\InvalidTrade;
use App\Portfolio\Domain\Portfolio;
use App\Portfolio\Domain\Side;
use App\Portfolio\Domain\Trade;
use App\Portfolio\Domain\TradeId;
use App\Portfolio\Domain\TradeRepository;
use App\Shared\Application\Currencies;
use App\Shared\Application\RetryTransaction;
use App\Shared\Application\TransactionRunner;
use App\Shared\Domain\Exception\IdempotencyKeyReused;
use App\Shared\Domain\Money;
use Psr\Clock\ClockInterface;

final readonly class RecordTradeHandler
{
    public function __construct(
        private TransactionRunner $transactions,
        private TradeRepository $trades,
        private Currencies $currencies,
        private ClockInterface $clock,
    ) {}

    public function __invoke(RecordTrade $command): RecordedTrade
    {
        $asset = $this->currencies->get($command->asset);
        $quote = $this->currencies->get($command->quote);
        $side = Side::tryFrom($command->side) ?? throw InvalidTrade::badSide($command->side);

        $trade = Trade::of(
            TradeId::generate(),
            $command->portfolio,
            $side,
            Money::parse($command->quantity, $asset),
            Money::parse($command->total, $quote),
            Money::parse($command->fee, $this->currencies->get($command->feeCurrency ?? $command->quote)),
            $command->executedAt ?? $this->clock->now(),
        );

        return $this->transactions->run(function () use ($command, $trade): RecordedTrade {
            $existing = $this->trades->findByIdempotencyKey($command->idempotencyKey);

            if ($existing !== null) {
                return $this->replay($command, $existing, $trade);
            }

            $this->trades->lockPortfolio($trade->portfolio);

            // Replays the history with the new trade in its place, which may be in the past:
            // a late-booked sell is refused if the position at that moment couldn't cover it.
            $history = [...$this->trades->forPortfolio($trade->portfolio), $trade];
            usort($history, static fn(Trade $a, Trade $b): int => $a->executedAt <=> $b->executedAt);
            Portfolio::replay($history);

            if (!$this->trades->add($trade, $command->idempotencyKey)) {
                throw new RetryTransaction('A concurrent request used this idempotency key first.');
            }

            return new RecordedTrade(TradeView::of($trade), replayed: false);
        });
    }

    private function replay(RecordTrade $command, Trade $existing, Trade $requested): RecordedTrade
    {
        $same = $existing->portfolio === $requested->portfolio
            && $existing->side === $requested->side
            && $existing->quantity->equals($requested->quantity)
            && $existing->total->equals($requested->total)
            && $existing->fee->equals($requested->fee)
            && ($command->executedAt === null || $existing->executedAt->format('U.u') === $command->executedAt->format('U.u'));

        if (!$same) {
            throw new IdempotencyKeyReused($command->idempotencyKey);
        }

        return new RecordedTrade(TradeView::of($existing), replayed: true);
    }
}
