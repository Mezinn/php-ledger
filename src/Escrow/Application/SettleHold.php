<?php

declare(strict_types=1);

namespace App\Escrow\Application;

use App\Escrow\Domain\HoldAction;
use App\Escrow\Domain\HoldId;
use App\Escrow\Domain\Party;
use App\Shared\Domain\IdempotencyKey;

/**
 * Release, refund, dispute or resolve: everything that happens to a hold after it opens.
 */
final readonly class SettleHold
{
    private function __construct(
        public IdempotencyKey $idempotencyKey,
        public HoldId $hold,
        public HoldAction $action,
    ) {}

    public static function release(IdempotencyKey $idempotencyKey, HoldId $hold): self
    {
        return new self($idempotencyKey, $hold, HoldAction::Released);
    }

    public static function refund(IdempotencyKey $idempotencyKey, HoldId $hold): self
    {
        return new self($idempotencyKey, $hold, HoldAction::Refunded);
    }

    public static function dispute(IdempotencyKey $idempotencyKey, HoldId $hold): self
    {
        return new self($idempotencyKey, $hold, HoldAction::Disputed);
    }

    public static function resolve(IdempotencyKey $idempotencyKey, HoldId $hold, Party $winner): self
    {
        return new self($idempotencyKey, $hold, match ($winner) {
            Party::Buyer => HoldAction::ResolvedForBuyer,
            Party::Seller => HoldAction::ResolvedForSeller,
        });
    }
}
