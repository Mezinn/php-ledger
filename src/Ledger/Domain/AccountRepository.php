<?php

declare(strict_types=1);

namespace App\Ledger\Domain;

use App\Ledger\Domain\Exception\AccountNotFound;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Currency;
use App\Shared\Domain\IdempotencyKey;

interface AccountRepository
{
    /**
     * @throws AccountNotFound
     */
    public function get(AccountId $id): Account;

    /**
     * Locks the accounts for the rest of the transaction, always in the order of their ids so
     * that two transactions over the same accounts queue up instead of deadlocking.
     *
     * @param list<AccountId> $ids
     *
     * @return array<string, Account> by id
     *
     * @throws AccountNotFound
     */
    public function lockForUpdate(array $ids): array;

    /**
     * Stores a new wallet account. Returns false, and stores nothing, when an account was
     * already opened with this idempotency key.
     */
    public function add(Account $account, IdempotencyKey $idempotencyKey): bool;

    public function findByIdempotencyKey(IdempotencyKey $idempotencyKey): ?Account;

    /**
     * The one account of this system type and currency. The schema creates them with the currency.
     */
    public function systemAccount(AccountType $type, Currency $currency): AccountId;

    /**
     * @param list<Account> $accounts locked by lockForUpdate() in the current transaction
     */
    public function saveBalances(array $accounts): void;
}
