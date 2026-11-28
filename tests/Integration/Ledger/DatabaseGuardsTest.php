<?php

declare(strict_types=1);

use App\Shared\Application\TransactionRunner;
use Doctrine\DBAL\Exception\DriverException;

/*
 * The schema keeps the ledger's rules even against code that bypasses the domain.
 */

beforeEach(function (): void {
    $this->alice = $this->wallet('USD', '100.00');
    $this->external = (string) $this->connection()->fetchOne("SELECT id FROM accounts WHERE type = 'external' AND currency = 'USD'");
});

it('refuses a transaction that does not balance, at commit', function (): void {
    $connection = $this->connection();

    $this->service(TransactionRunner::class)->run(function () use ($connection): void {
        $connection->executeStatement("INSERT INTO transactions VALUES ('00000000-0000-7000-8000-000000000001', 'manual-1', repeat('0', 64), 'manual', NULL, now())");
        $connection->executeStatement(
            "INSERT INTO postings (transaction_id, account_id, currency, amount, balance_after) VALUES ('00000000-0000-7000-8000-000000000001', ?, 'USD', -100, 0), ('00000000-0000-7000-8000-000000000001', ?, 'USD', 99, 0)",
            [$this->external, $this->alice->value],
        );
    });
})->throws(DriverException::class, 'does not balance: USD -1');

it('refuses a transaction with a single posting', function (): void {
    $connection = $this->connection();

    $this->service(TransactionRunner::class)->run(function () use ($connection): void {
        $connection->executeStatement("INSERT INTO transactions VALUES ('00000000-0000-7000-8000-000000000002', 'manual-2', repeat('0', 64), 'manual', NULL, now())");
        $connection->executeStatement(
            "INSERT INTO postings (transaction_id, account_id, currency, amount, balance_after) VALUES ('00000000-0000-7000-8000-000000000002', ?, 'USD', 100, 0)",
            [$this->alice->value],
        );
    });
})->throws(DriverException::class, 'at least 2 are required');

it('refuses a posting in another currency than its account', function (): void {
    $this->connection()->executeStatement(
        "INSERT INTO postings (transaction_id, account_id, currency, amount, balance_after) SELECT id, ?, 'EUR', 1, 1 FROM transactions LIMIT 1",
        [$this->wallet('USD', owner: 'carol')->value],
    );
})->throws(DriverException::class, 'postings_account_id_currency_fkey');

it('refuses a negative balance on a wallet', function (): void {
    $this->connection()->executeStatement('UPDATE accounts SET balance = -1 WHERE id = ?', [$this->alice->value]);
})->throws(DriverException::class, 'accounts_no_overdraft');

it('never lets history be rewritten', function (string $sql): void {
    $this->connection()->executeStatement($sql);
})->throws(DriverException::class, 'append-only')->with([
    'UPDATE postings SET amount = amount * 2',
    'DELETE FROM postings',
    "UPDATE transactions SET kind = 'other'",
    'DELETE FROM transactions',
]);
