<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Persistence;

use App\Ledger\Domain\Account;
use App\Ledger\Domain\AccountRepository;
use App\Ledger\Domain\AccountType;
use App\Ledger\Domain\Exception\AccountNotFound;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Currency;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Infrastructure\Persistence\Row;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use LogicException;

final class DbalAccountRepository implements AccountRepository
{
    private const string SELECT = <<<'SQL'
        SELECT a.id, a.type, a.currency, c.scale, a.owner, a.balance
        FROM accounts a
        JOIN currencies c ON c.code = a.currency
        SQL;

    /** @var array<string, AccountId> system accounts never change, so they're looked up once */
    private array $systemAccounts = [];

    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function get(AccountId $id): Account
    {
        $row = $this->connection->fetchAssociative(self::SELECT . ' WHERE a.id = ?', [$id->value]);

        return $row === false ? throw new AccountNotFound($id) : self::hydrate($row);
    }

    public function lockForUpdate(array $ids): array
    {
        $values = array_values(array_unique(array_map(static fn(AccountId $id): string => $id->value, $ids)));
        sort($values);

        // ORDER BY runs before the row locks are taken, so every caller locks in the same order.
        $rows = $this->connection->fetchAllAssociative(
            self::SELECT . ' WHERE a.id IN (?) ORDER BY a.id FOR UPDATE OF a',
            [$values],
            [ArrayParameterType::STRING],
        );

        $accounts = [];

        foreach ($rows as $row) {
            $account = self::hydrate($row);
            $accounts[$account->id->value] = $account;
        }

        foreach ($ids as $id) {
            if (!isset($accounts[$id->value])) {
                throw new AccountNotFound($id);
            }
        }

        return $accounts;
    }

    public function add(Account $account, IdempotencyKey $idempotencyKey): bool
    {
        $inserted = $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO accounts (id, type, currency, owner, balance, idempotency_key)
                VALUES (?, ?, ?, ?, ?, ?)
                ON CONFLICT (idempotency_key) DO NOTHING
                SQL,
            [
                $account->id->value,
                $account->type->value,
                $account->currency->code,
                $account->owner,
                $account->balance()->minorAsString(),
                $idempotencyKey->value,
            ],
        );

        return $inserted === 1;
    }

    public function findByIdempotencyKey(IdempotencyKey $idempotencyKey): ?Account
    {
        $row = $this->connection->fetchAssociative(self::SELECT . ' WHERE a.idempotency_key = ?', [$idempotencyKey->value]);

        return $row === false ? null : self::hydrate($row);
    }

    public function systemAccount(AccountType $type, Currency $currency): AccountId
    {
        if (!$type->isSystem()) {
            throw new LogicException(sprintf('"%s" is not a system account type.', $type->value));
        }

        $key = $type->value . ':' . $currency->code;

        if (!isset($this->systemAccounts[$key])) {
            $id = $this->connection->fetchOne('SELECT id FROM accounts WHERE type = ? AND currency = ?', [$type->value, $currency->code]);

            if (!is_string($id)) {
                throw new LogicException(sprintf('There is no %s account for %s; currencies are added by a migration.', $type->value, $currency->code));
            }

            $this->systemAccounts[$key] = AccountId::fromString($id);
        }

        return $this->systemAccounts[$key];
    }

    public function saveBalances(array $accounts): void
    {
        foreach ($accounts as $account) {
            $this->connection->executeStatement(
                'UPDATE accounts SET balance = ? WHERE id = ?',
                [$account->balance()->minorAsString(), $account->id->value],
            );
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Account
    {
        $balance = Row::money($row, 'balance');

        return Account::restore(
            AccountId::fromString(Row::string($row, 'id')),
            AccountType::from(Row::string($row, 'type')),
            $balance->currency,
            Row::nullableString($row, 'owner'),
            $balance,
        );
    }
}
