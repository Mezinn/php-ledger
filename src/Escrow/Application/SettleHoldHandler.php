<?php

declare(strict_types=1);

namespace App\Escrow\Application;

use App\Escrow\Domain\Hold;
use App\Escrow\Domain\HoldAction;
use App\Escrow\Domain\HoldRepository;
use App\Escrow\Domain\Leg;
use App\Escrow\Domain\Party;
use App\Shared\Application\RetryTransaction;
use App\Shared\Application\TransactionRunner;
use App\Shared\Domain\Exception\IdempotencyKeyReused;
use App\Shared\Domain\IdempotencyKey;
use DateTimeImmutable;
use LogicException;
use Psr\Clock\ClockInterface;

final readonly class SettleHoldHandler
{
    public function __construct(
        private TransactionRunner $transactions,
        private HoldRepository $holds,
        private EscrowLedger $ledger,
        private ClockInterface $clock,
    ) {}

    public function __invoke(SettleHold $command): HoldResult
    {
        return $this->transactions->run(function () use ($command): HoldResult {
            $recorded = $this->holds->findAction($command->idempotencyKey);

            if ($recorded !== null) {
                [$id, $action] = $recorded;

                if (!$id->equals($command->hold) || $action !== $command->action) {
                    throw new IdempotencyKeyReused($command->idempotencyKey);
                }

                return new HoldResult(HoldView::of($this->holds->get($id), $this->holds->history($id)), replayed: true);
            }

            $hold = $this->holds->lock($command->hold);
            $now = $this->clock->now();
            $legs = $this->apply($hold, $command->action, $now);

            if (!$this->holds->record($hold->id, $command->action, $command->idempotencyKey, $now)) {
                throw new RetryTransaction('A concurrent request used this idempotency key first.');
            }

            if ($legs !== []) {
                // One settlement per hold, whatever the path to it: the key is the hold's, not the
                // request's, so the ledger itself refuses to pay a hold out twice.
                $this->ledger->book(
                    IdempotencyKey::fromString(sprintf('hold:%s:settle', $hold->id->value)),
                    'escrow.' . $hold->status()->value,
                    $legs,
                    $hold->id->value,
                );
            }

            $this->holds->save($hold);

            return new HoldResult(HoldView::of($hold, $this->holds->history($hold->id)), replayed: false);
        });
    }

    /**
     * @return list<Leg>
     */
    private function apply(Hold $hold, HoldAction $action, DateTimeImmutable $now): array
    {
        $accounts = $this->ledger->accountsFor($hold->amount->currency);

        return match ($action) {
            HoldAction::Released => $hold->release($accounts, $now),
            HoldAction::Refunded => $hold->refund($accounts, $now),
            HoldAction::Disputed => $hold->dispute(),
            HoldAction::ResolvedForBuyer => $hold->resolve(Party::Buyer, $accounts, $now),
            HoldAction::ResolvedForSeller => $hold->resolve(Party::Seller, $accounts, $now),
            HoldAction::Opened => throw new LogicException('A hold is opened with OpenHold.'),
        };
    }
}
