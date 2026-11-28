<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Persistence;

use App\Ledger\Application\History\AccountHistory;
use App\Ledger\Application\History\HistoryLine;
use App\Ledger\Application\History\HistoryPage;
use App\Ledger\Domain\Account;
use App\Shared\Domain\Money;
use App\Shared\Infrastructure\Persistence\Row;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final readonly class DbalAccountHistory implements AccountHistory
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function page(Account $account, int $limit, ?int $before): HistoryPage
    {
        // One row more than asked for tells whether there's a next page. Served by the
        // (account_id, id DESC) index whatever the depth.
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT p.id, p.transaction_id, t.kind, t.reference, p.amount, p.balance_after, t.posted_at
                FROM postings p
                JOIN transactions t ON t.id = p.transaction_id
                WHERE p.account_id = :account AND p.id < :before
                ORDER BY p.id DESC
                LIMIT :limit
                SQL,
            ['account' => $account->id->value, 'before' => $before ?? PHP_INT_MAX, 'limit' => $limit + 1],
            ['before' => ParameterType::INTEGER, 'limit' => ParameterType::INTEGER],
        );

        $lines = [];

        foreach (array_slice($rows, 0, $limit) as $row) {
            $lines[] = new HistoryLine(
                Row::int($row['id'] ?? null),
                Row::string($row, 'transaction_id'),
                Row::string($row, 'kind'),
                Row::nullableString($row, 'reference'),
                Money::ofMinor(Row::string($row, 'amount'), $account->currency),
                Money::ofMinor(Row::string($row, 'balance_after'), $account->currency),
                Row::dateTime($row, 'posted_at'),
            );
        }

        $last = $lines === [] ? null : $lines[array_key_last($lines)];

        return new HistoryPage($lines, count($rows) > $limit && $last !== null ? $last->sequence : null);
    }
}
