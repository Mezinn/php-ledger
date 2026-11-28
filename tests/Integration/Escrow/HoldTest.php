<?php

declare(strict_types=1);

use App\Escrow\Application\GetHoldHandler;
use App\Escrow\Application\OpenHold;
use App\Escrow\Application\OpenHoldHandler;
use App\Escrow\Application\SettleHold;
use App\Escrow\Application\SettleHoldHandler;
use App\Escrow\Domain\Exception\DealAlreadyHeld;
use App\Escrow\Domain\Exception\HoldNotInState;
use App\Escrow\Domain\Exception\InvalidHold;
use App\Escrow\Domain\HoldId;
use App\Escrow\Domain\Party;
use App\Ledger\Domain\Exception\InsufficientFunds;
use App\Shared\Application\Reconciler;
use App\Shared\Domain\Exception\IdempotencyKeyReused;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Infrastructure\Process\Parallel;

beforeEach(function (): void {
    $this->seller = $this->wallet('BTC', '1.0', 'seller');
    $this->buyer = $this->wallet('BTC', owner: 'buyer');
    $this->open = $this->service(OpenHoldHandler::class);
    $this->settle = $this->service(SettleHoldHandler::class);
    $this->escrowBalance = fn(): string => (string) $this->connection()->fetchOne("SELECT balance FROM accounts WHERE type = 'escrow' AND currency = 'BTC'");
});

it('locks, then releases to the buyer minus the fee', function (): void {
    $hold = ($this->open)(new OpenHold(self::key(), 'deal-1', $this->seller, $this->buyer, '0.25', '0.0025'))->hold;

    expect($this->balance($this->seller))->toBe('0.75000000')
        ->and(($this->escrowBalance)())->toBe('25000000');

    $released = ($this->settle)(SettleHold::release(self::key(), HoldId::fromString($hold->id)))->hold;

    expect($released->status)->toBe('released')
        ->and($this->balance($this->buyer))->toBe('0.24750000')
        ->and(($this->escrowBalance)())->toBe('0')
        ->and(array_map(fn(array $event): string => $event[0]->value, $released->history))->toBe(['opened', 'released'])
        ->and($this->service(Reconciler::class)->discrepancies())->toBe([]);
});

it('refunds the seller in full', function (): void {
    $hold = ($this->open)(new OpenHold(self::key(), 'deal-1', $this->seller, $this->buyer, '0.25', '0.0025'))->hold;
    ($this->settle)(SettleHold::refund(self::key(), HoldId::fromString($hold->id)));

    expect($this->balance($this->seller))->toBe('1.00000000')
        ->and($this->balance($this->buyer))->toBe('0.00000000');
});

it('keeps disputed funds locked until an arbiter decides', function (): void {
    $id = HoldId::fromString(($this->open)(new OpenHold(self::key(), 'deal-1', $this->seller, $this->buyer, '0.5'))->hold->id);
    ($this->settle)(SettleHold::dispute(self::key(), $id));

    expect(fn() => ($this->settle)(SettleHold::release(self::key(), $id)))->toThrow(HoldNotInState::class)
        ->and(($this->escrowBalance)())->toBe('50000000');

    ($this->settle)(SettleHold::resolve(self::key(), $id, Party::Buyer));

    expect($this->balance($this->buyer))->toBe('0.50000000')
        ->and(($this->service(GetHoldHandler::class))($id)->status)->toBe('released');
});

it('opens nothing when the seller cannot cover the amount', function (): void {
    expect(fn() => ($this->open)(new OpenHold(self::key(), 'deal-1', $this->seller, $this->buyer, '1.5')))->toThrow(InsufficientFunds::class)
        ->and($this->connection()->fetchOne('SELECT count(*) FROM holds'))->toBe(0);
});

it('allows one hold per deal', function (): void {
    ($this->open)(new OpenHold(self::key(), 'deal-1', $this->seller, $this->buyer, '0.1'));
    ($this->open)(new OpenHold(self::key(), 'deal-1', $this->seller, $this->buyer, '0.1'));
})->throws(DealAlreadyHeld::class);

it('replays a repeated open or release, and refuses a key reused for something else', function (): void {
    $key = self::key();
    $first = ($this->open)(new OpenHold($key, 'deal-1', $this->seller, $this->buyer, '0.1'));
    $again = ($this->open)(new OpenHold($key, 'deal-1', $this->seller, $this->buyer, '0.1'));
    $id = HoldId::fromString($first->hold->id);

    $releaseKey = self::key();
    ($this->settle)(SettleHold::release($releaseKey, $id));
    $releasedAgain = ($this->settle)(SettleHold::release($releaseKey, $id));

    expect($again->replayed)->toBeTrue()
        ->and($again->hold->id)->toBe($first->hold->id)
        ->and($releasedAgain->replayed)->toBeTrue()
        ->and($this->balance($this->buyer))->toBe('0.10000000')
        ->and(fn() => ($this->settle)(SettleHold::refund($releaseKey, $id)))->toThrow(IdempotencyKeyReused::class);
});

it('refuses a hold between wallets of different currencies', function (): void {
    ($this->open)(new OpenHold(self::key(), 'deal-1', $this->seller, $this->wallet('USD', owner: 'buyer'), '0.1'));
})->throws(InvalidHold::class);

it('lets exactly one of a release and a refund racing for the same hold win', function (): void {
    $id = HoldId::fromString(($this->open)(new OpenHold(self::key(), 'deal-1', $this->seller, $this->buyer, '0.4', '0.004'))->hold->id);
    $settle = $this->settle;

    $results = $this->service(Parallel::class)->run(8, static function (int $worker) use ($settle, $id): array {
        $key = IdempotencyKey::fromString('race-worker-' . $worker);

        try {
            $settle($worker % 2 === 0 ? SettleHold::release($key, $id) : SettleHold::refund($key, $id));

            return ['won' => $worker % 2 === 0 ? 'release' : 'refund'];
        } catch (HoldNotInState) {
            return ['won' => null];
        }
    });

    $winners = array_values(array_filter(array_column($results, 'won')));
    $buyerGot = $this->balance($this->buyer);
    $sellerHas = $this->balance($this->seller);

    expect($winners)->toHaveCount(1)
        ->and([$buyerGot, $sellerHas])->toBe($winners[0] === 'release' ? ['0.39600000', '0.60000000'] : ['0.00000000', '1.00000000'])
        ->and(($this->escrowBalance)())->toBe('0')
        ->and($this->connection()->fetchOne("SELECT count(*) FROM transactions WHERE kind LIKE 'escrow.%'"))->toBe(2)
        ->and($this->service(Reconciler::class)->discrepancies())->toBe([]);
});

it('lets reconciliation catch money taken out of escrow without settling a hold', function (): void {
    ($this->open)(new OpenHold(self::key(), 'deal-1', $this->seller, $this->buyer, '0.25'));
    $this->connection()->executeStatement("UPDATE accounts SET balance = 0 WHERE type = 'escrow' AND currency = 'BTC'");

    expect($this->service(Reconciler::class)->discrepancies())
        ->toContain('Each escrow account holds exactly the unsettled holds: escrow BTC: balance 0, unsettled holds 25000000 (minor units)');
});
