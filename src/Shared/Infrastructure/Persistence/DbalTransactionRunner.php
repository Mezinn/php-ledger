<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence;

use App\Shared\Application\RetryTransaction;
use App\Shared\Application\TransactionRunner;
use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\RetryableException;
use Throwable;

final readonly class DbalTransactionRunner implements TransactionRunner
{
    public const int MAX_ATTEMPTS = 5;

    public function __construct(
        private Connection $connection,
    ) {}

    public function run(Closure $work): mixed
    {
        if ($this->connection->isTransactionActive()) {
            // Joins the outer transaction through a savepoint. Retrying is the outer call's job.
            return $this->once($work);
        }

        for ($attempt = 1; ; ++$attempt) {
            try {
                return $this->once($work);
            } catch (RetryableException|RetryTransaction $exception) {
                // Postgres has already rolled the whole transaction back, so retry the whole unit.
                // Rows are locked in id order, so deadlocks are not expected here.
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * Not Connection::transactional(): when COMMIT itself fails, e.g. because a deferred constraint
     * trigger refused the transaction, Postgres has already rolled it back, and transactional()'s
     * own rollback attempt then hides the real error behind "there is no active transaction".
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    private function once(Closure $work): mixed
    {
        $this->connection->beginTransaction();

        try {
            $result = $work();
        } catch (Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        }

        $this->connection->commit();

        return $result;
    }
}
