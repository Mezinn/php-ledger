<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Reconciliation;

use App\Shared\Application\ReconciliationCheck;
use App\Shared\Infrastructure\Persistence\Row;
use Doctrine\DBAL\Connection;

/**
 * Each posting's balance_after is the running total of the account's postings up to it.
 *
 * Postings of one account are inserted under that account's row lock, so their ids are in booking
 * order and a running sum over them must reproduce every balance_after. A gap means a posting was
 * booked against a balance that wasn't the latest one: a lost update.
 */
final readonly class RunningBalancesAreContinuous implements ReconciliationCheck
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function description(): string
    {
        return 'Every posting\'s balance_after is the running sum of the account\'s postings';
    }

    public function discrepancies(): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT account_id, id, balance_after, running
            FROM (
                SELECT account_id, id, balance_after,
                       sum(amount) OVER (PARTITION BY account_id ORDER BY id) AS running
                FROM postings
            ) AS p
            WHERE balance_after <> running
            ORDER BY account_id, id
            LIMIT 100
            SQL);

        return array_map(static fn(array $row): string => sprintf(
            'posting %d on account %s: balance_after %s, running sum %s',
            Row::int($row['id'] ?? null),
            Row::string($row, 'account_id'),
            Row::string($row, 'balance_after'),
            Row::string($row, 'running'),
        ), $rows);
    }
}
