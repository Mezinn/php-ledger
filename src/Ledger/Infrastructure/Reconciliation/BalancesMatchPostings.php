<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Reconciliation;

use App\Shared\Application\ReconciliationCheck;
use App\Shared\Infrastructure\Persistence\Row;
use Doctrine\DBAL\Connection;

/**
 * The stored balance of every account equals the sum of its postings.
 */
final readonly class BalancesMatchPostings implements ReconciliationCheck
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function description(): string
    {
        return 'Every account balance equals the sum of its postings';
    }

    public function discrepancies(): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT a.id, a.currency, a.balance, coalesce(p.total, 0) AS recomputed
            FROM accounts a
            LEFT JOIN (SELECT account_id, sum(amount) AS total FROM postings GROUP BY account_id) p ON p.account_id = a.id
            WHERE a.balance <> coalesce(p.total, 0)
            ORDER BY a.id
            LIMIT 100
            SQL);

        return array_map(static fn(array $row): string => sprintf(
            'account %s (%s): stored %s, postings sum to %s (minor units)',
            Row::string($row, 'id'),
            Row::string($row, 'currency'),
            Row::string($row, 'balance'),
            Row::string($row, 'recomputed'),
        ), $rows);
    }
}
