<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

use App\Shared\Domain\IdempotencyKey;

interface TradeRepository
{
    /**
     * Serialises writers of one portfolio for the rest of the transaction, so that two sells
     * can't both pass the "enough held" check against the same lots.
     */
    public function lockPortfolio(string $portfolio): void;

    /**
     * @return list<Trade> in execution order
     */
    public function forPortfolio(string $portfolio): array;

    /**
     * Returns false, and stores nothing, if a trade was already recorded under the key.
     */
    public function add(Trade $trade, IdempotencyKey $idempotencyKey): bool;

    public function findByIdempotencyKey(IdempotencyKey $idempotencyKey): ?Trade;
}
