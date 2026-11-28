<?php

declare(strict_types=1);

namespace App\Escrow\Infrastructure\Reconciliation;

use App\Shared\Application\ReconciliationCheck;
use App\Shared\Infrastructure\Persistence\Row;
use Doctrine\DBAL\Connection;

/**
 * The escrow account of each currency holds exactly the amounts of the holds that are still
 * open or disputed: no money stuck in escrow, none paid out of it twice.
 */
final readonly class EscrowCoversUnsettledHolds implements ReconciliationCheck
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function description(): string
    {
        return 'Each escrow account holds exactly the unsettled holds';
    }

    public function discrepancies(): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT a.currency, a.balance, coalesce(h.total, 0) AS held
            FROM accounts a
            LEFT JOIN (
                SELECT currency, sum(amount) AS total
                FROM holds
                WHERE status IN ('open', 'disputed')
                GROUP BY currency
            ) h ON h.currency = a.currency
            WHERE a.type = 'escrow' AND a.balance <> coalesce(h.total, 0)
            ORDER BY a.currency
            SQL);

        return array_map(static fn(array $row): string => sprintf(
            'escrow %s: balance %s, unsettled holds %s (minor units)',
            Row::string($row, 'currency'),
            Row::string($row, 'balance'),
            Row::string($row, 'held'),
        ), $rows);
    }
}
