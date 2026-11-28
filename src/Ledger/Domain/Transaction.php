<?php

declare(strict_types=1);

namespace App\Ledger\Domain;

use App\Ledger\Domain\Exception\InvalidTransaction;
use App\Ledger\Domain\Exception\UnbalancedTransaction;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Domain\Money;
use DateTimeImmutable;

/**
 * A journal entry: two or more postings that move money between accounts and, per currency,
 * sum to zero. Money is never created or destroyed inside the ledger, only moved; deposits and
 * withdrawals move it to and from the external account of the currency.
 *
 * Transactions are immutable once booked. A mistake is corrected with a new transaction that
 * reverses it, never by editing history; the database enforces that too.
 */
final readonly class Transaction
{
    private const string KIND_PATTERN = '/^[a-z][a-z0-9_.]{1,63}$/';

    /**
     * @param non-empty-list<Posting> $postings
     */
    private function __construct(
        public TransactionId $id,
        public IdempotencyKey $idempotencyKey,
        public string $fingerprint,
        public string $kind,
        public ?string $reference,
        public array $postings,
        public DateTimeImmutable $postedAt,
    ) {}

    /**
     * Validates the entries, applies them to the locked accounts and records the result.
     *
     * @param list<Entry> $entries
     * @param array<string, Account> $accounts every account the entries name, by id
     */
    public static function post(
        TransactionId $id,
        IdempotencyKey $idempotencyKey,
        string $kind,
        array $entries,
        array $accounts,
        ?string $reference,
        DateTimeImmutable $postedAt,
    ): self {
        $fingerprint = self::fingerprint($kind, $entries, $reference);
        $postings = [];

        foreach ($entries as $entry) {
            $account = $accounts[$entry->account->value] ?? throw InvalidTransaction::accountNotLoaded($entry->account);
            $postings[] = new Posting($entry->account, $entry->amount, $account->post($entry->amount));
        }

        if ($postings === []) {
            throw InvalidTransaction::tooFewEntries();
        }

        return new self($id, $idempotencyKey, $fingerprint, $kind, $reference, $postings, $postedAt);
    }

    /**
     * @param non-empty-list<Posting> $postings
     */
    public static function restore(
        TransactionId $id,
        IdempotencyKey $idempotencyKey,
        string $fingerprint,
        string $kind,
        ?string $reference,
        array $postings,
        DateTimeImmutable $postedAt,
    ): self {
        return new self($id, $idempotencyKey, $fingerprint, $kind, $reference, $postings, $postedAt);
    }

    /**
     * Checks that the entries form a valid transaction and returns a digest of what they ask for.
     * Two requests with the same idempotency key must have the same fingerprint, or the second
     * one is a different request reusing the key.
     *
     * @param list<Entry> $entries
     */
    public static function fingerprint(string $kind, array $entries, ?string $reference): string
    {
        if (preg_match(self::KIND_PATTERN, $kind) !== 1) {
            throw InvalidTransaction::badKind($kind);
        }

        if (count($entries) < 2) {
            throw InvalidTransaction::tooFewEntries();
        }

        /** @var array<string, Money> $sums */
        $sums = [];
        $legs = [];

        foreach ($entries as $entry) {
            if ($entry->amount->isZero()) {
                throw InvalidTransaction::zeroAmount($entry->account);
            }

            if (isset($legs[$entry->account->value])) {
                throw InvalidTransaction::accountTwice($entry->account);
            }

            $code = $entry->amount->currency->code;
            $sums[$code] = isset($sums[$code]) ? $sums[$code]->plus($entry->amount) : $entry->amount;
            $legs[$entry->account->value] = [$entry->account->value, $code, $entry->amount->minorAsString()];
        }

        foreach ($sums as $sum) {
            if (!$sum->isZero()) {
                throw new UnbalancedTransaction($sum);
            }
        }

        ksort($legs);

        return hash('sha256', json_encode([$kind, $reference, array_values($legs)], JSON_THROW_ON_ERROR));
    }

    public function postingFor(string $accountId): ?Posting
    {
        foreach ($this->postings as $posting) {
            if ($posting->account->value === $accountId) {
                return $posting;
            }
        }

        return null;
    }
}
