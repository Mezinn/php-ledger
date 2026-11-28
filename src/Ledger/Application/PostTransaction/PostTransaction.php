<?php

declare(strict_types=1);

namespace App\Ledger\Application\PostTransaction;

use App\Ledger\Domain\Entry;
use App\Shared\Domain\IdempotencyKey;

/**
 * The ledger's one write: book a balanced set of entries, once per idempotency key.
 * Other contexts move money only through this command.
 */
final readonly class PostTransaction
{
    /**
     * @param list<Entry> $entries
     */
    public function __construct(
        public IdempotencyKey $idempotencyKey,
        public string $kind,
        public array $entries,
        public ?string $reference = null,
    ) {}
}
