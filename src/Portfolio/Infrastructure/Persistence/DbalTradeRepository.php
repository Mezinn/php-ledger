<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Persistence;

use App\Portfolio\Domain\Side;
use App\Portfolio\Domain\Trade;
use App\Portfolio\Domain\TradeId;
use App\Portfolio\Domain\TradeRepository;
use App\Shared\Domain\Currency;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Domain\Money;
use App\Shared\Infrastructure\Persistence\Row;
use Doctrine\DBAL\Connection;

final readonly class DbalTradeRepository implements TradeRepository
{
    private const string SELECT = <<<'SQL'
        SELECT t.id, t.portfolio, t.side,
               t.asset, a.scale AS asset_scale, t.quantity,
               t.quote, q.scale AS quote_scale, t.total,
               t.fee_currency, f.scale AS fee_scale, t.fee,
               t.executed_at
        FROM trades t
        JOIN currencies a ON a.code = t.asset
        JOIN currencies q ON q.code = t.quote
        JOIN currencies f ON f.code = t.fee_currency
        SQL;

    public function __construct(
        private Connection $connection,
    ) {}

    public function lockPortfolio(string $portfolio): void
    {
        $this->connection->executeStatement('INSERT INTO portfolios (id) VALUES (?) ON CONFLICT DO NOTHING', [$portfolio]);
        $this->connection->executeStatement('SELECT 1 FROM portfolios WHERE id = ? FOR UPDATE', [$portfolio]);
    }

    public function forPortfolio(string $portfolio): array
    {
        return array_map(
            self::hydrate(...),
            $this->connection->fetchAllAssociative(self::SELECT . ' WHERE t.portfolio = ? ORDER BY t.executed_at, t.id', [$portfolio]),
        );
    }

    public function add(Trade $trade, IdempotencyKey $idempotencyKey): bool
    {
        return $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO trades (id, portfolio, idempotency_key, side, asset, quantity, quote, total, fee_currency, fee, executed_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON CONFLICT (idempotency_key) DO NOTHING
                SQL,
            [
                $trade->id->value,
                $trade->portfolio,
                $idempotencyKey->value,
                $trade->side->value,
                $trade->quantity->currency->code,
                $trade->quantity->minorAsString(),
                $trade->total->currency->code,
                $trade->total->minorAsString(),
                $trade->fee->currency->code,
                $trade->fee->minorAsString(),
                Row::formatDateTime($trade->executedAt),
            ],
        ) === 1;
    }

    public function findByIdempotencyKey(IdempotencyKey $idempotencyKey): ?Trade
    {
        $row = $this->connection->fetchAssociative(self::SELECT . ' WHERE t.idempotency_key = ?', [$idempotencyKey->value]);

        return $row === false ? null : self::hydrate($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Trade
    {
        $money = static fn(string $amount, string $code, string $scale): Money => Money::ofMinor(
            Row::string($row, $amount),
            Currency::of(Row::string($row, $code), Row::int($row[$scale] ?? null)),
        );

        return Trade::of(
            TradeId::fromString(Row::string($row, 'id')),
            Row::string($row, 'portfolio'),
            Side::from(Row::string($row, 'side')),
            $money('quantity', 'asset', 'asset_scale'),
            $money('total', 'quote', 'quote_scale'),
            $money('fee', 'fee_currency', 'fee_scale'),
            Row::dateTime($row, 'executed_at'),
        );
    }
}
