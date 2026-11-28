<?php

declare(strict_types=1);

use App\Escrow\Domain\EscrowAccounts;
use App\Escrow\Domain\Exception\HoldNotInState;
use App\Escrow\Domain\Exception\InvalidHold;
use App\Escrow\Domain\Hold;
use App\Escrow\Domain\HoldId;
use App\Escrow\Domain\HoldStatus;
use App\Escrow\Domain\Leg;
use App\Escrow\Domain\Party;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;

function btc(string $amount): Money
{
    return Money::parse($amount, Currency::of('BTC', 8));
}

/**
 * @param list<Leg> $legs
 *
 * @return array<string, string> account id => signed amount
 */
function legs(array $legs): array
{
    $byAccount = [];

    foreach ($legs as $leg) {
        $byAccount[$leg->account->value] = $leg->amount->toDecimal();
    }

    return $byAccount;
}

beforeEach(function (): void {
    $this->seller = AccountId::generate();
    $this->buyer = AccountId::generate();
    $this->accounts = new EscrowAccounts(AccountId::generate(), AccountId::generate());
    $this->hold = Hold::open(HoldId::generate(), 'deal-1', $this->seller, $this->buyer, btc('0.5'), btc('0.001'), new DateTimeImmutable());
});

it('locks the seller\'s funds in escrow when the deal opens', function (): void {
    expect(legs($this->hold->openingLegs($this->accounts)))->toBe([
        $this->seller->value => '-0.50000000',
        $this->accounts->escrow->value => '0.50000000',
    ]);
});

it('pays the buyer minus the fee on release', function (): void {
    $legs = $this->hold->release($this->accounts, new DateTimeImmutable());

    expect(legs($legs))->toBe([
        $this->accounts->escrow->value => '-0.50000000',
        $this->buyer->value => '0.49900000',
        $this->accounts->fees->value => '0.00100000',
    ])
        ->and($this->hold->status())->toBe(HoldStatus::Released)
        ->and($this->hold->settledAt())->not->toBeNull();
});

it('returns everything to the seller on refund, without a fee', function (): void {
    expect(legs($this->hold->refund($this->accounts, new DateTimeImmutable())))->toBe([
        $this->accounts->escrow->value => '-0.50000000',
        $this->seller->value => '0.50000000',
    ]);
});

it('moves no money on dispute and only lets an arbiter settle afterwards', function (): void {
    expect($this->hold->dispute())->toBe([])
        ->and($this->hold->status())->toBe(HoldStatus::Disputed)
        ->and(fn() => $this->hold->release($this->accounts, new DateTimeImmutable()))->toThrow(HoldNotInState::class)
        ->and(fn() => $this->hold->refund($this->accounts, new DateTimeImmutable()))->toThrow(HoldNotInState::class);

    $legs = $this->hold->resolve(Party::Seller, $this->accounts, new DateTimeImmutable());

    expect(legs($legs)[$this->seller->value])->toBe('0.50000000')
        ->and($this->hold->status())->toBe(HoldStatus::Refunded);
});

it('settles a dispute for the buyer like a release', function (): void {
    $this->hold->dispute();

    expect(legs($this->hold->resolve(Party::Buyer, $this->accounts, new DateTimeImmutable()))[$this->buyer->value])->toBe('0.49900000')
        ->and($this->hold->status())->toBe(HoldStatus::Released);
});

it('settles once', function (string $first, string $second): void {
    $now = new DateTimeImmutable();
    $act = fn(string $action) => match ($action) {
        'release' => $this->hold->release($this->accounts, $now),
        'refund' => $this->hold->refund($this->accounts, $now),
        'dispute' => $this->hold->dispute(),
        'resolve' => $this->hold->resolve(Party::Buyer, $this->accounts, $now),
    };

    $act($first);
    $act($second);
})->throws(HoldNotInState::class)->with([
    ['release', 'release'],
    ['release', 'refund'],
    ['refund', 'release'],
    ['refund', 'dispute'],
    ['release', 'resolve'],
]);

it('refuses holds that make no sense', function (Closure $open): void {
    $open($this->seller, $this->buyer);
})->throws(InvalidHold::class)->with([
    'zero amount' => fn(AccountId $s, AccountId $b) => Hold::open(HoldId::generate(), 'd', $s, $b, btc('0'), btc('0'), new DateTimeImmutable()),
    'fee as large as the amount' => fn(AccountId $s, AccountId $b) => Hold::open(HoldId::generate(), 'd', $s, $b, btc('1'), btc('1'), new DateTimeImmutable()),
    'negative fee' => fn(AccountId $s, AccountId $b) => Hold::open(HoldId::generate(), 'd', $s, $b, btc('1'), btc('-0.1'), new DateTimeImmutable()),
    'seller is buyer' => fn(AccountId $s) => Hold::open(HoldId::generate(), 'd', $s, $s, btc('1'), btc('0'), new DateTimeImmutable()),
    'bad deal reference' => fn(AccountId $s, AccountId $b) => Hold::open(HoldId::generate(), 'deal 1', $s, $b, btc('1'), btc('0'), new DateTimeImmutable()),
]);
