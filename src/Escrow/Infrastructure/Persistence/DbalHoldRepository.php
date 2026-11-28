<?php

declare(strict_types=1);

namespace App\Escrow\Infrastructure\Persistence;

use App\Escrow\Domain\Exception\HoldNotFound;
use App\Escrow\Domain\Hold;
use App\Escrow\Domain\HoldAction;
use App\Escrow\Domain\HoldId;
use App\Escrow\Domain\HoldRepository;
use App\Escrow\Domain\HoldStatus;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Domain\Money;
use App\Shared\Infrastructure\Persistence\Row;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

final readonly class DbalHoldRepository implements HoldRepository
{
    private const string SELECT = <<<'SQL'
        SELECT h.id, h.deal_reference, h.seller_account, h.buyer_account, h.currency, c.scale,
               h.amount, h.fee, h.status, h.opened_at, h.settled_at
        FROM holds h
        JOIN currencies c ON c.code = h.currency
        WHERE h.id = ?
        SQL;

    public function __construct(
        private Connection $connection,
    ) {}

    public function get(HoldId $id): Hold
    {
        $row = $this->connection->fetchAssociative(self::SELECT, [$id->value]);

        return $row === false ? throw new HoldNotFound($id) : self::hydrate($row);
    }

    public function lock(HoldId $id): Hold
    {
        $row = $this->connection->fetchAssociative(self::SELECT . ' FOR UPDATE OF h', [$id->value]);

        return $row === false ? throw new HoldNotFound($id) : self::hydrate($row);
    }

    public function existsForDeal(string $deal): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM holds WHERE deal_reference = ?', [$deal]) !== false;
    }

    public function add(Hold $hold): bool
    {
        return $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO holds (id, deal_reference, seller_account, buyer_account, currency, amount, fee, status, opened_at, settled_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON CONFLICT DO NOTHING
                SQL,
            [
                $hold->id->value,
                $hold->deal,
                $hold->seller->value,
                $hold->buyer->value,
                $hold->amount->currency->code,
                $hold->amount->minorAsString(),
                $hold->fee->minorAsString(),
                $hold->status()->value,
                Row::formatDateTime($hold->openedAt),
                self::formatNullable($hold->settledAt()),
            ],
        ) === 1;
    }

    public function save(Hold $hold): void
    {
        $this->connection->executeStatement(
            'UPDATE holds SET status = ?, settled_at = ? WHERE id = ?',
            [$hold->status()->value, self::formatNullable($hold->settledAt()), $hold->id->value],
        );
    }

    public function record(HoldId $id, HoldAction $action, IdempotencyKey $idempotencyKey, DateTimeImmutable $at): bool
    {
        return $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO hold_events (hold_id, action, idempotency_key, occurred_at)
                VALUES (?, ?, ?, ?)
                ON CONFLICT (idempotency_key) DO NOTHING
                SQL,
            [$id->value, $action->value, $idempotencyKey->value, Row::formatDateTime($at)],
        ) === 1;
    }

    public function findAction(IdempotencyKey $idempotencyKey): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT hold_id, action FROM hold_events WHERE idempotency_key = ?',
            [$idempotencyKey->value],
        );

        return $row === false
            ? null
            : [HoldId::fromString(Row::string($row, 'hold_id')), HoldAction::from(Row::string($row, 'action'))];
    }

    public function history(HoldId $id): array
    {
        return array_map(
            static fn(array $row): array => [HoldAction::from(Row::string($row, 'action')), Row::dateTime($row, 'occurred_at')],
            $this->connection->fetchAllAssociative(
                'SELECT action, occurred_at FROM hold_events WHERE hold_id = ? ORDER BY id',
                [$id->value],
            ),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Hold
    {
        $amount = Row::money($row, 'amount');
        $settledAt = Row::nullableString($row, 'settled_at');

        return Hold::restore(
            HoldId::fromString(Row::string($row, 'id')),
            Row::string($row, 'deal_reference'),
            AccountId::fromString(Row::string($row, 'seller_account')),
            AccountId::fromString(Row::string($row, 'buyer_account')),
            $amount,
            Money::ofMinor(Row::string($row, 'fee'), $amount->currency),
            HoldStatus::from(Row::string($row, 'status')),
            Row::dateTime($row, 'opened_at'),
            $settledAt === null ? null : new DateTimeImmutable($settledAt),
        );
    }

    private static function formatNullable(?DateTimeImmutable $value): ?string
    {
        return $value === null ? null : Row::formatDateTime($value);
    }
}
