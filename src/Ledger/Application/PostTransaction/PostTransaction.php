<?php

declare(strict_types=1);

namespace App\Ledger\Application\PostTransaction;

use App\Ledger\Domain\Entry;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Domain\Money;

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

    /**
     * For callers outside the ledger, which speak in account ids and amounts, not in entries.
     *
     * @param list<array{AccountId, Money}> $legs
     */
    public static function fromLegs(IdempotencyKey $idempotencyKey, string $kind, array $legs, ?string $reference = null): self
    {
        return new self(
            $idempotencyKey,
            $kind,
            array_map(static fn(array $leg): Entry => new Entry($leg[0], $leg[1]), $legs),
            $reference,
        );
    }
}
