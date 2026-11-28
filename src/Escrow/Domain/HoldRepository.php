<?php

declare(strict_types=1);

namespace App\Escrow\Domain;

use App\Escrow\Domain\Exception\HoldNotFound;
use App\Shared\Domain\IdempotencyKey;
use DateTimeImmutable;

interface HoldRepository
{
    /**
     * @throws HoldNotFound
     */
    public function get(HoldId $id): Hold;

    /**
     * Locks the hold for the rest of the transaction, so that a release and a refund racing
     * for the same hold run one after the other and the second sees the first's result.
     *
     * @throws HoldNotFound
     */
    public function lock(HoldId $id): Hold;

    public function existsForDeal(string $deal): bool;

    /**
     * Returns false, and stores nothing, if the id or the deal is already taken.
     */
    public function add(Hold $hold): bool;

    public function save(Hold $hold): void;

    /**
     * Records what happened to the hold under the request's idempotency key. Returns false,
     * and records nothing, if the key was used before.
     */
    public function record(HoldId $id, HoldAction $action, IdempotencyKey $idempotencyKey, DateTimeImmutable $at): bool;

    /**
     * @return array{HoldId, HoldAction}|null the action recorded under the key, if any
     */
    public function findAction(IdempotencyKey $idempotencyKey): ?array;

    /**
     * @return list<array{HoldAction, DateTimeImmutable}> oldest first
     */
    public function history(HoldId $id): array;
}
