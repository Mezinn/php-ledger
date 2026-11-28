<?php

declare(strict_types=1);

namespace App\Rates\Infrastructure\Persistence;

use App\Rates\Domain\ExchangeRate;
use App\Rates\Domain\QuoteBook;
use App\Shared\Domain\Currency;
use App\Shared\Infrastructure\Persistence\Row;
use Brick\Math\BigDecimal;
use Doctrine\DBAL\Connection;

final readonly class DbalQuoteBook implements QuoteBook
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function save(ExchangeRate $quote): void
    {
        // BTC/USD replaces USD/BTC: one quote per pair, so the graph never holds two
        // disagreeing rates for the same conversion.
        $this->connection->executeStatement(
            'DELETE FROM exchange_rates WHERE base = ? AND quote = ?',
            [$quote->quote->code, $quote->base->code],
        );
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO exchange_rates (base, quote, rate, as_of) VALUES (?, ?, ?, ?)
                ON CONFLICT (base, quote) DO UPDATE SET rate = excluded.rate, as_of = excluded.as_of
                SQL,
            [$quote->base->code, $quote->quote->code, $quote->rate->toString(), Row::formatDateTime($quote->asOf)],
        );
    }

    public function all(): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT r.base, b.scale AS base_scale, r.quote, q.scale AS quote_scale, r.rate, r.as_of
            FROM exchange_rates r
            JOIN currencies b ON b.code = r.base
            JOIN currencies q ON q.code = r.quote
            ORDER BY r.base, r.quote
            SQL);

        return array_map(static fn(array $row): ExchangeRate => ExchangeRate::of(
            Currency::of(Row::string($row, 'base'), Row::int($row['base_scale'] ?? null)),
            Currency::of(Row::string($row, 'quote'), Row::int($row['quote_scale'] ?? null)),
            BigDecimal::of(Row::string($row, 'rate'))->strippedOfTrailingZeros(),
            Row::dateTime($row, 'as_of'),
        ), $rows);
    }
}
