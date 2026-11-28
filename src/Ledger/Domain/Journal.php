<?php

declare(strict_types=1);

namespace App\Ledger\Domain;

use App\Shared\Domain\IdempotencyKey;

/**
 * The append-only book of transactions.
 */
interface Journal
{
    /**
     * Appends the transaction and its postings. Returns false, and appends nothing, when a
     * transaction with the same idempotency key is already there.
     */
    public function append(Transaction $transaction): bool;

    public function findByIdempotencyKey(IdempotencyKey $idempotencyKey): ?Transaction;
}
