<?php

declare(strict_types=1);

namespace App\Shared\Application;

use Closure;

/**
 * Runs a unit of work in one database transaction.
 *
 * The outermost call owns the transaction and retries the whole unit when the database
 * reports a deadlock or a serialization failure, or when the work throws RetryTransaction.
 * A nested call joins the transaction around it and never retries on its own, because
 * after such an error the outer transaction is already lost.
 */
interface TransactionRunner
{
    /**
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function run(Closure $work): mixed;
}
