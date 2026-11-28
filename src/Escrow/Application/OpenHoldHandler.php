<?php

declare(strict_types=1);

namespace App\Escrow\Application;

use App\Escrow\Domain\Exception\DealAlreadyHeld;
use App\Escrow\Domain\Exception\InvalidHold;
use App\Escrow\Domain\Hold;
use App\Escrow\Domain\HoldAction;
use App\Escrow\Domain\HoldId;
use App\Escrow\Domain\HoldRepository;
use App\Shared\Application\RetryTransaction;
use App\Shared\Application\TransactionRunner;
use App\Shared\Domain\Exception\IdempotencyKeyReused;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Domain\Money;
use Psr\Clock\ClockInterface;

final readonly class OpenHoldHandler
{
    public function __construct(
        private TransactionRunner $transactions,
        private HoldRepository $holds,
        private EscrowLedger $ledger,
        private ClockInterface $clock,
    ) {}

    public function __invoke(OpenHold $command): HoldResult
    {
        $currency = $this->ledger->walletCurrency($command->seller);

        if (!$this->ledger->walletCurrency($command->buyer)->equals($currency)) {
            throw InvalidHold::currencyMismatch();
        }

        $amount = Money::parse($command->amount, $currency);
        $fee = Money::parse($command->fee, $currency);

        return $this->transactions->run(function () use ($command, $amount, $fee): HoldResult {
            $recorded = $this->holds->findAction($command->idempotencyKey);

            if ($recorded !== null) {
                return $this->replay($command, $recorded, $amount, $fee);
            }

            if ($this->holds->existsForDeal($command->deal)) {
                throw new DealAlreadyHeld($command->deal);
            }

            $now = $this->clock->now();
            $hold = Hold::open(HoldId::generate(), $command->deal, $command->seller, $command->buyer, $amount, $fee, $now);

            // Either insert waits on a unique index while a concurrent request for the same key
            // or deal commits; then it inserts nothing and the retry answers from the stored state.
            if (!$this->holds->add($hold) || !$this->holds->record($hold->id, HoldAction::Opened, $command->idempotencyKey, $now)) {
                throw new RetryTransaction('A concurrent request opened this hold or deal first.');
            }

            // Fails with insufficient funds and rolls the hold back with it.
            $this->ledger->book(
                IdempotencyKey::fromString(sprintf('hold:%s:open', $hold->id->value)),
                'escrow.open',
                $hold->openingLegs($this->ledger->accountsFor($amount->currency)),
                $hold->id->value,
            );

            return new HoldResult(HoldView::of($hold, $this->holds->history($hold->id)), replayed: false);
        });
    }

    /**
     * @param array{HoldId, HoldAction} $recorded
     */
    private function replay(OpenHold $command, array $recorded, Money $amount, Money $fee): HoldResult
    {
        [$id, $action] = $recorded;
        $hold = $this->holds->get($id);

        $same = $action === HoldAction::Opened
            && $hold->deal === $command->deal
            && $hold->seller->equals($command->seller)
            && $hold->buyer->equals($command->buyer)
            && $hold->amount->equals($amount)
            && $hold->fee->equals($fee);

        if (!$same) {
            throw new IdempotencyKeyReused($command->idempotencyKey);
        }

        return new HoldResult(HoldView::of($hold, $this->holds->history($id)), replayed: true);
    }
}
