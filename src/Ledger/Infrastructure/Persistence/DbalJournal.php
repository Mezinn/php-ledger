<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Persistence;

use App\Ledger\Domain\Journal;
use App\Ledger\Domain\Posting;
use App\Ledger\Domain\Transaction;
use App\Ledger\Domain\TransactionId;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Infrastructure\Persistence\Row;
use Doctrine\DBAL\Connection;
use UnexpectedValueException;

final readonly class DbalJournal implements Journal
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function append(Transaction $transaction): bool
    {
        // Waits on the unique index if a concurrent transaction holds the same key, and then
        // inserts nothing if that one committed.
        $inserted = $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO transactions (id, idempotency_key, fingerprint, kind, reference, posted_at)
                VALUES (?, ?, ?, ?, ?, ?)
                ON CONFLICT (idempotency_key) DO NOTHING
                SQL,
            [
                $transaction->id->value,
                $transaction->idempotencyKey->value,
                $transaction->fingerprint,
                $transaction->kind,
                $transaction->reference,
                Row::formatDateTime($transaction->postedAt),
            ],
        );

        if ($inserted !== 1) {
            return false;
        }

        $values = [];
        $parameters = [];

        foreach ($transaction->postings as $posting) {
            $values[] = '(?, ?, ?, ?, ?)';
            array_push(
                $parameters,
                $transaction->id->value,
                $posting->account->value,
                $posting->amount->currency->code,
                $posting->amount->minorAsString(),
                $posting->balanceAfter->minorAsString(),
            );
        }

        $this->connection->executeStatement(
            'INSERT INTO postings (transaction_id, account_id, currency, amount, balance_after) VALUES ' . implode(', ', $values),
            $parameters,
        );

        return true;
    }

    public function findByIdempotencyKey(IdempotencyKey $idempotencyKey): ?Transaction
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, idempotency_key, fingerprint, kind, reference, posted_at FROM transactions WHERE idempotency_key = ?',
            [$idempotencyKey->value],
        );

        if ($row === false) {
            return null;
        }

        $postings = array_map(
            static fn(array $posting): Posting => new Posting(
                AccountId::fromString(Row::string($posting, 'account_id')),
                Row::money($posting, 'amount'),
                Row::money($posting, 'balance_after'),
            ),
            $this->connection->fetchAllAssociative(
                <<<'SQL'
                    SELECT p.account_id, p.currency, c.scale, p.amount, p.balance_after
                    FROM postings p
                    JOIN currencies c ON c.code = p.currency
                    WHERE p.transaction_id = ?
                    ORDER BY p.id
                    SQL,
                [Row::string($row, 'id')],
            ),
        );

        if ($postings === []) {
            throw new UnexpectedValueException(sprintf('Transaction %s has no postings.', Row::string($row, 'id')));
        }

        return Transaction::restore(
            TransactionId::fromString(Row::string($row, 'id')),
            IdempotencyKey::fromString(Row::string($row, 'idempotency_key')),
            Row::string($row, 'fingerprint'),
            Row::string($row, 'kind'),
            Row::nullableString($row, 'reference'),
            $postings,
            Row::dateTime($row, 'posted_at'),
        );
    }
}
