<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Reconciliation;

use App\Shared\Application\ReconciliationCheck;
use App\Shared\Infrastructure\Persistence\Row;
use Doctrine\DBAL\Connection;

/**
 * Every transaction has two or more postings and sums to zero per currency. The deferred trigger
 * already refuses anything else at commit; this re-checks what's on disk.
 */
final readonly class TransactionsBalance implements ReconciliationCheck
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function description(): string
    {
        return 'Every transaction has two or more postings and sums to zero per currency';
    }

    public function discrepancies(): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT t.id, count(p.id) AS legs, string_agg(DISTINCT p.currency, ',') AS currencies
            FROM transactions t
            LEFT JOIN postings p ON p.transaction_id = t.id
            GROUP BY t.id
            HAVING count(p.id) < 2
                OR EXISTS (
                    SELECT 1 FROM postings q WHERE q.transaction_id = t.id
                    GROUP BY q.currency HAVING sum(q.amount) <> 0
                )
            LIMIT 100
            SQL);

        return array_map(static fn(array $row): string => sprintf(
            'transaction %s: %d posting(s) in %s do not balance',
            Row::string($row, 'id'),
            Row::int($row['legs'] ?? null),
            Row::nullableString($row, 'currencies') ?? 'no currency',
        ), $rows);
    }
}
