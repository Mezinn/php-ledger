<?php

declare(strict_types=1);

use App\Ledger\Application\History\GetAccountHistoryHandler;
use App\Ledger\Application\MoveMoney\Deposit;
use App\Ledger\Application\MoveMoney\MoveMoneyHandler;
use App\Ledger\Application\MoveMoney\Transfer;
use App\Ledger\Application\MoveMoney\Withdraw;
use App\Ledger\Domain\Exception\InsufficientFunds;
use App\Ledger\Domain\Exception\InvalidTransaction;
use App\Shared\Domain\Exception\CurrencyMismatch;
use App\Shared\Domain\Exception\IdempotencyKeyReused;
use App\Shared\Domain\Exception\InvalidValue;

beforeEach(function (): void {
    $this->money = $this->service(MoveMoneyHandler::class);
});

it('deposits, transfers with a fee and withdraws', function (): void {
    $alice = $this->wallet('USD', '100.00');
    $bob = $this->wallet('USD', owner: 'bob');

    $transfer = $this->money->transfer(new Transfer(self::key(), $alice, $bob, '30.00', fee: '0.50'));
    $this->money->withdraw(new Withdraw(self::key(), $bob, '10.00'));

    expect($this->balance($alice))->toBe('69.50')
        ->and($this->balance($bob))->toBe('20.00')
        ->and($transfer->transaction->postings)->toHaveCount(3)
        ->and($transfer->replayed)->toBeFalse();
});

it('books a request once however often it is sent', function (): void {
    $alice = $this->wallet('USD', '100.00');
    $bob = $this->wallet('USD', owner: 'bob');
    $key = self::key();

    $first = $this->money->transfer(new Transfer($key, $alice, $bob, '10.00'));
    $again = $this->money->transfer(new Transfer($key, $alice, $bob, '10.00'));

    expect($again->replayed)->toBeTrue()
        ->and($again->transaction->id)->toBe($first->transaction->id)
        ->and($again->transaction->postings[0]->balanceAfter->toDecimal())->toBe('90.00')
        ->and($this->balance($alice))->toBe('90.00');
});

it('refuses a key reused for a different request', function (): void {
    $alice = $this->wallet('USD', '100.00');
    $bob = $this->wallet('USD', owner: 'bob');
    $key = self::key();

    $this->money->transfer(new Transfer($key, $alice, $bob, '10.00'));
    $this->money->transfer(new Transfer($key, $alice, $bob, '10.01'));
})->throws(IdempotencyKeyReused::class);

it('leaves nothing behind when a transfer fails, not even the key', function (): void {
    $alice = $this->wallet('USD', '5.00');
    $bob = $this->wallet('USD', owner: 'bob');
    $key = self::key();

    expect(fn() => $this->money->transfer(new Transfer($key, $alice, $bob, '10.00')))->toThrow(InsufficientFunds::class);

    // Top up and retry with the same key: the earlier failure didn't burn it.
    $this->money->deposit(new Deposit(self::key(), $alice, '5.00'));
    $retry = $this->money->transfer(new Transfer($key, $alice, $bob, '10.00'));

    expect($retry->replayed)->toBeFalse()
        ->and($this->balance($alice))->toBe('0.00')
        ->and($this->connection()->fetchOne('SELECT count(*) FROM transactions WHERE kind = ?', ['transfer']))->toBe(1);
});

it('refuses amounts that are not positive or more precise than the currency', function (string $amount, string $exception): void {
    $alice = $this->wallet('USD', '100.00');
    $bob = $this->wallet('USD', owner: 'bob');

    expect(fn() => $this->money->transfer(new Transfer(self::key(), $alice, $bob, $amount)))->toThrow($exception);
})->with([
    'zero' => ['0', InvalidTransaction::class],
    'negative' => ['-1', InvalidTransaction::class],
    'below a cent' => ['0.001', InvalidValue::class],
]);

it('refuses moving money between currencies', function (): void {
    $this->money->transfer(new Transfer(self::key(), $this->wallet('USD', '10.00'), $this->wallet('EUR', owner: 'bob'), '1.00'));
})->throws(CurrencyMismatch::class);

it('pages through history newest first without offsets', function (): void {
    $alice = $this->wallet('USD');

    foreach (range(1, 5) as $i) {
        $this->money->deposit(new Deposit(self::key(), $alice, $i . '.00'));
    }

    $history = $this->service(GetAccountHistoryHandler::class);
    $first = $history($alice, limit: 2);
    $second = $history($alice, limit: 2, before: $first->nextBefore);
    $last = $history($alice, limit: 2, before: $second->nextBefore);

    expect(array_map(fn($line) => $line->amount->toDecimal(), [...$first->lines, ...$second->lines, ...$last->lines]))
        ->toBe(['5.00', '4.00', '3.00', '2.00', '1.00'])
        ->and($first->lines[0]->balanceAfter->toDecimal())->toBe('15.00')
        ->and($last->nextBefore)->toBeNull();
});

it('refuses a history page size out of range', function (): void {
    ($this->service(GetAccountHistoryHandler::class))($this->wallet(), limit: 1000);
})->throws(InvalidValue::class);

it('does not take deposits into system accounts', function (): void {
    $escrow = $this->connection()->fetchOne("SELECT id FROM accounts WHERE type = 'escrow' AND currency = 'USD'");
    $this->money->deposit(new Deposit(self::key(), App\Shared\Domain\AccountId::fromString((string) $escrow), '1.00'));
})->throws(InvalidTransaction::class);
