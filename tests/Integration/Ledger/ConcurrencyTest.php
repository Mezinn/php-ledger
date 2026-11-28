<?php

declare(strict_types=1);

use App\Ledger\Application\MoveMoney\MoveMoneyHandler;
use App\Ledger\Application\MoveMoney\Transfer;
use App\Ledger\Domain\Exception\InsufficientFunds;
use App\Shared\Application\Reconciler;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Infrastructure\Process\Parallel;
use Random\Engine\Mt19937;
use Random\Randomizer;

/*
 * Real parallel writers: forked processes, each with its own Postgres connection, hammering the
 * same accounts. These are the tests that would catch a lost update, a double spend or a deadlock.
 */

const WORKERS = 8;

it('keeps every balance right under parallel transfers between the same few accounts', function (): void {
    $wallets = array_map(fn(int $i): AccountId => $this->wallet('USD', '1000.00', 'owner-' . $i), range(1, 10));
    $money = $this->service(MoveMoneyHandler::class);

    $results = $this->service(Parallel::class)->run(WORKERS, static function (int $worker) use ($wallets, $money): array {
        $random = new Randomizer(new Mt19937($worker));
        $done = ['booked' => 0, 'refused' => 0];

        for ($i = 0; $i < 150; ++$i) {
            // pickArrayKeys() keeps the array's order, so flip a coin for the direction.
            [$from, $to] = $random->shuffleArray($random->pickArrayKeys($wallets, 2));
            $amount = sprintf('%d.%02d', $random->getInt(0, 49), $random->getInt(1, 99));

            try {
                $money->transfer(new Transfer(IdempotencyKey::fromString(sprintf('load-%d-%d', $worker, $i)), $wallets[$from], $wallets[$to], $amount, fee: '0.01'));
                ++$done['booked'];
            } catch (InsufficientFunds) {
                ++$done['refused'];
            }
        }

        return $done;
    });

    $booked = array_sum(array_column($results, 'booked'));
    $total = $this->connection()->fetchOne("SELECT sum(balance) FROM accounts WHERE type = 'wallet'");
    $fees = $this->connection()->fetchOne("SELECT balance FROM accounts WHERE type = 'fees' AND currency = 'USD'");

    expect($booked + array_sum(array_column($results, 'refused')))->toBe(WORKERS * 150)
        ->and($booked)->toBeGreaterThan(WORKERS * 100)
        // Money only moved: what left the wallets is exactly the fees, one cent per transfer.
        ->and($fees)->toBe((string) $booked)
        ->and($total)->toBe((string) (10 * 100000 - $booked))
        ->and($this->connection()->fetchOne("SELECT count(*) FROM accounts WHERE type = 'wallet' AND balance < 0"))->toBe(0)
        ->and($this->service(Reconciler::class)->discrepancies())->toBe([]);
});

it('books a request once when it arrives on several connections at the same moment', function (): void {
    $alice = $this->wallet('USD', '100.00');
    $bob = $this->wallet('USD', owner: 'bob');
    $money = $this->service(MoveMoneyHandler::class);
    $key = IdempotencyKey::fromString('the-same-key-everywhere');

    $results = $this->service(Parallel::class)->run(WORKERS, static function () use ($money, $key, $alice, $bob): array {
        $posted = $money->transfer(new Transfer($key, $alice, $bob, '60.00'));

        return ['transaction' => $posted->transaction->id, 'replayed' => $posted->replayed];
    });

    expect(array_unique(array_column($results, 'transaction')))->toHaveCount(1)
        ->and(array_filter(array_column($results, 'replayed'), static fn(mixed $replayed): bool => $replayed === false))->toHaveCount(1)
        ->and($this->balance($alice))->toBe('40.00')
        ->and($this->balance($bob))->toBe('60.00');
});

it('never spends the same funds twice when every worker drains one wallet', function (): void {
    $alice = $this->wallet('USD', '100.00');
    $targets = array_map(fn(int $i): AccountId => $this->wallet('USD', owner: 'target-' . $i), range(1, WORKERS));
    $money = $this->service(MoveMoneyHandler::class);

    // Each worker tries to move 30.00 out of a 100.00 wallet: at most three can succeed.
    $results = $this->service(Parallel::class)->run(WORKERS, static function (int $worker) use ($money, $alice, $targets): array {
        try {
            $money->transfer(new Transfer(IdempotencyKey::fromString('drain-worker-' . $worker), $alice, $targets[$worker], '30.00'));

            return ['booked' => true];
        } catch (InsufficientFunds) {
            return ['booked' => false];
        }
    });

    expect(array_filter(array_column($results, 'booked')))->toHaveCount(3)
        ->and($this->balance($alice))->toBe('10.00')
        ->and($this->service(Reconciler::class)->discrepancies())->toBe([]);
});

it('serialises many writers paying into one hot account without losing a cent', function (): void {
    $merchant = $this->wallet('USD', owner: 'merchant');
    $payers = array_map(fn(int $i): AccountId => $this->wallet('USD', '100.00', 'payer-' . $i), range(1, WORKERS));
    $money = $this->service(MoveMoneyHandler::class);

    $this->service(Parallel::class)->run(WORKERS, static function (int $worker) use ($money, $payers, $merchant): array {
        for ($i = 0; $i < 100; ++$i) {
            $money->transfer(new Transfer(IdempotencyKey::fromString(sprintf('hot-payer-%d-%d', $worker, $i)), $payers[$worker], $merchant, '0.25'));
        }

        return [];
    });

    expect($this->balance($merchant))->toBe('200.00')
        ->and($this->service(Reconciler::class)->discrepancies())->toBe([]);
});
