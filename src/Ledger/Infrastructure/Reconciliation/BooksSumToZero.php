<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Reconciliation;

use App\Shared\Application\ReconciliationCheck;
use App\Shared\Infrastructure\Persistence\Row;
use Doctrine\DBAL\Connection;

/**
 * Per currency, all balances together are zero: what customers, escrow and fees hold is exactly
 * what the external account owes the outside world.
 */
final readonly class BooksSumToZero implements ReconciliationCheck
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function description(): string
    {
        return 'All balances of a currency sum to zero';
    }

    public function discrepancies(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT currency, sum(balance) AS total FROM accounts GROUP BY currency HAVING sum(balance) <> 0 ORDER BY currency',
        );

        return array_map(static fn(array $row): string => sprintf(
            '%s balances sum to %s minor units',
            Row::string($row, 'currency'),
            Row::string($row, 'total'),
        ), $rows);
    }
}
