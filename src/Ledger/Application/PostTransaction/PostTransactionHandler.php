<?php

declare(strict_types=1);

namespace App\Ledger\Application\PostTransaction;

use App\Ledger\Application\View\TransactionView;
use App\Ledger\Domain\AccountRepository;
use App\Ledger\Domain\Journal;
use App\Ledger\Domain\Transaction;
use App\Ledger\Domain\TransactionId;
use App\Shared\Application\RetryTransaction;
use App\Shared\Application\TransactionRunner;
use App\Shared\Domain\Exception\IdempotencyKeyReused;
use Psr\Clock\ClockInterface;

final readonly class PostTransactionHandler
{
    public function __construct(
        private TransactionRunner $transactions,
        private AccountRepository $accounts,
        private Journal $journal,
        private ClockInterface $clock,
    ) {}

    public function __invoke(PostTransaction $command): PostedTransaction
    {
        // Validates the shape and the balance before anything touches the database.
        $fingerprint = Transaction::fingerprint($command->kind, $command->entries, $command->reference);

        return $this->transactions->run(function () use ($command, $fingerprint): PostedTransaction {
            $replay = $this->replay($command, $fingerprint);

            if ($replay !== null) {
                return $replay;
            }

            $accounts = $this->accounts->lockForUpdate(array_map(static fn($entry) => $entry->account, $command->entries));

            // A concurrent request with the same key holds the same locks, so by the time we have
            // them it has committed. Read committed lets this second look see it.
            $replay = $this->replay($command, $fingerprint);

            if ($replay !== null) {
                return $replay;
            }

            $transaction = Transaction::post(
                TransactionId::generate(),
                $command->idempotencyKey,
                $command->kind,
                $command->entries,
                $accounts,
                $command->reference,
                $this->clock->now(),
            );

            // The unique index on the key is the last word: if a request for other accounts
            // took the key meanwhile, start over and the replay check above answers it.
            if (!$this->journal->append($transaction)) {
                throw new RetryTransaction('The idempotency key was taken by a concurrent request.');
            }

            $this->accounts->saveBalances(array_values($accounts));

            return new PostedTransaction(TransactionView::of($transaction), replayed: false);
        });
    }

    private function replay(PostTransaction $command, string $fingerprint): ?PostedTransaction
    {
        $existing = $this->journal->findByIdempotencyKey($command->idempotencyKey);

        if ($existing === null) {
            return null;
        }

        if ($existing->fingerprint !== $fingerprint) {
            throw new IdempotencyKeyReused($command->idempotencyKey);
        }

        return new PostedTransaction(TransactionView::of($existing), replayed: true);
    }
}
