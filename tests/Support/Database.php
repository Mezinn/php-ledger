<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use LogicException;

final class Database
{
    /** Seeded by the migrations and kept: the currencies, and the system accounts in `accounts`. */
    private const array KEEP = ['currencies', 'accounts', 'doctrine_migration_versions'];

    /**
     * Empties every table the tests write to and keeps what the migrations seeded, with the
     * system accounts' balances back at zero.
     *
     * TRUNCATE doesn't fire the row triggers that make the journal append-only, which is
     * exactly why only tests do this, and only against the _test database.
     */
    public static function reset(Connection $connection): void
    {
        $database = $connection->getDatabase();

        if ($database === null || !str_ends_with($database, '_test')) {
            throw new LogicException(sprintf('Refusing to reset "%s": tests only run against a *_test database.', (string) $database));
        }

        $tables = array_diff(
            $connection->fetchFirstColumn("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename"),
            self::KEEP,
        );

        if ($tables !== []) {
            $connection->executeStatement('TRUNCATE ' . implode(', ', $tables) . ' RESTART IDENTITY');
        }

        $connection->executeStatement("DELETE FROM accounts WHERE type = 'wallet'");
        $connection->executeStatement('UPDATE accounts SET balance = 0');
    }
}
