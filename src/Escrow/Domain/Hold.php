<?php

declare(strict_types=1);

namespace App\Escrow\Domain;

use App\Escrow\Domain\Exception\HoldNotInState;
use App\Escrow\Domain\Exception\InvalidHold;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Money;
use DateTimeImmutable;

/**
 * Funds locked for one P2P deal.
 *
 * The seller's crypto moves to the escrow account when the deal opens. When the seller confirms
 * the buyer's fiat payment arrived, it's released to the buyer minus the platform fee. If the deal
 * is cancelled it's refunded to the seller. Either side can dispute an open hold; then only an
 * arbiter's decision settles it.
 *
 *     open ──release──▶ released
 *       │ ╲──refund───▶ refunded
 *       └──dispute──▶ disputed ──resolve(buyer)──▶ released
 *                              └─resolve(seller)─▶ refunded
 *
 * Every transition returns the ledger legs it needs; the hold never touches balances itself.
 */
final class Hold
{
    private function __construct(
        public readonly HoldId $id,
        public readonly string $deal,
        public readonly AccountId $seller,
        public readonly AccountId $buyer,
        public readonly Money $amount,
        public readonly Money $fee,
        private HoldStatus $status,
        public readonly DateTimeImmutable $openedAt,
        private ?DateTimeImmutable $settledAt,
    ) {}

    public static function open(
        HoldId $id,
        string $deal,
        AccountId $seller,
        AccountId $buyer,
        Money $amount,
        Money $fee,
        DateTimeImmutable $now,
    ): self {
        if (preg_match('/^[A-Za-z0-9_.:-]{1,64}$/', $deal) !== 1) {
            throw InvalidHold::badDealReference($deal);
        }

        if ($seller->equals($buyer)) {
            throw InvalidHold::sameParty();
        }

        if (!$amount->isPositive()) {
            throw InvalidHold::amountNotPositive();
        }

        if ($fee->isNegative() || !$fee->isLessThan($amount)) {
            throw InvalidHold::feeOutOfRange();
        }

        return new self($id, $deal, $seller, $buyer, $amount, $fee, HoldStatus::Open, $now, null);
    }

    public static function restore(
        HoldId $id,
        string $deal,
        AccountId $seller,
        AccountId $buyer,
        Money $amount,
        Money $fee,
        HoldStatus $status,
        DateTimeImmutable $openedAt,
        ?DateTimeImmutable $settledAt,
    ): self {
        return new self($id, $deal, $seller, $buyer, $amount, $fee, $status, $openedAt, $settledAt);
    }

    public function status(): HoldStatus
    {
        return $this->status;
    }

    public function settledAt(): ?DateTimeImmutable
    {
        return $this->settledAt;
    }

    /**
     * @return list<Leg>
     */
    public function openingLegs(EscrowAccounts $accounts): array
    {
        return [
            new Leg($this->seller, $this->amount->negated()),
            new Leg($accounts->escrow, $this->amount),
        ];
    }

    /**
     * The seller confirmed the payment.
     *
     * @return list<Leg>
     */
    public function release(EscrowAccounts $accounts, DateTimeImmutable $now): array
    {
        $this->assertStatus(HoldStatus::Open, 'released');

        return $this->payBuyer($accounts, $now);
    }

    /**
     * The deal was cancelled before the payment.
     *
     * @return list<Leg>
     */
    public function refund(EscrowAccounts $accounts, DateTimeImmutable $now): array
    {
        $this->assertStatus(HoldStatus::Open, 'refunded');

        return $this->repaySeller($accounts, $now);
    }

    /**
     * Either side disagrees. No money moves until an arbiter resolves it.
     *
     * @return list<Leg> none
     */
    public function dispute(): array
    {
        $this->assertStatus(HoldStatus::Open, 'disputed');
        $this->status = HoldStatus::Disputed;

        return [];
    }

    /**
     * An arbiter decided who gets the funds.
     *
     * @return list<Leg>
     */
    public function resolve(Party $winner, EscrowAccounts $accounts, DateTimeImmutable $now): array
    {
        $this->assertStatus(HoldStatus::Disputed, 'resolved');

        return match ($winner) {
            Party::Buyer => $this->payBuyer($accounts, $now),
            Party::Seller => $this->repaySeller($accounts, $now),
        };
    }

    /**
     * @return list<Leg>
     */
    private function payBuyer(EscrowAccounts $accounts, DateTimeImmutable $now): array
    {
        $this->settle(HoldStatus::Released, $now);

        $legs = [
            new Leg($accounts->escrow, $this->amount->negated()),
            new Leg($this->buyer, $this->amount->minus($this->fee)),
        ];

        if ($this->fee->isPositive()) {
            $legs[] = new Leg($accounts->fees, $this->fee);
        }

        return $legs;
    }

    /**
     * @return list<Leg>
     */
    private function repaySeller(EscrowAccounts $accounts, DateTimeImmutable $now): array
    {
        $this->settle(HoldStatus::Refunded, $now);

        return [
            new Leg($accounts->escrow, $this->amount->negated()),
            new Leg($this->seller, $this->amount),
        ];
    }

    private function settle(HoldStatus $status, DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->settledAt = $now;
    }

    private function assertStatus(HoldStatus $expected, string $action): void
    {
        if ($this->status !== $expected) {
            throw new HoldNotInState($this->id, $this->status, $action);
        }
    }
}
