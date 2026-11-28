<?php

declare(strict_types=1);

namespace App\Ledger\Application\View;

use App\Ledger\Domain\Transaction;
use DateTimeImmutable;

final readonly class TransactionView
{
    /**
     * @param list<PostingView> $postings
     */
    public function __construct(
        public string $id,
        public string $kind,
        public ?string $reference,
        public DateTimeImmutable $postedAt,
        public array $postings,
    ) {}

    public static function of(Transaction $transaction): self
    {
        $postings = [];

        foreach ($transaction->postings as $posting) {
            $postings[] = new PostingView($posting->account->value, $posting->amount, $posting->balanceAfter);
        }

        return new self($transaction->id->value, $transaction->kind, $transaction->reference, $transaction->postedAt, $postings);
    }
}
