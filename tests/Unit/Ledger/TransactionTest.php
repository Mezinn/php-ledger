<?php

declare(strict_types=1);

use App\Ledger\Domain\Account;
use App\Ledger\Domain\AccountType;
use App\Ledger\Domain\Entry;
use App\Ledger\Domain\Exception\InsufficientFunds;
use App\Ledger\Domain\Exception\InvalidTransaction;
use App\Ledger\Domain\Exception\UnbalancedTransaction;
use App\Ledger\Domain\Transaction;
use App\Ledger\Domain\TransactionId;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Exception\CurrencyMismatch;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Domain\Money;

function usd(string $amount): Money
{
    return Money::parse($amount, Currency::of('USD', 2));
}

/**
 * @param list<Entry> $entries
 * @param list<Account> $accounts
 */
function post(array $entries, array $accounts, string $kind = 'transfer'): Transaction
{
    $byId = [];

    foreach ($accounts as $account) {
        $byId[$account->id->value] = $account;
    }

    return Transaction::post(TransactionId::generate(), IdempotencyKey::fromString('unit-test-key'), $kind, $entries, $byId, null, new DateTimeImmutable());
}

function wallet(string $balance = '0'): Account
{
    return Account::restore(AccountId::generate(), AccountType::Wallet, Currency::of('USD', 2), 'someone', usd($balance));
}

it('moves money between accounts and records the balance after each posting', function (): void {
    $alice = wallet('100.00');
    $bob = wallet('5.00');

    $transaction = post([Entry::from($alice->id, usd('30.00')), Entry::to($bob->id, usd('30.00'))], [$alice, $bob]);

    expect($alice->balance()->toDecimal())->toBe('70.00')
        ->and($bob->balance()->toDecimal())->toBe('35.00')
        ->and($transaction->postingFor($alice->id->value)?->balanceAfter->toDecimal())->toBe('70.00')
        ->and($transaction->postingFor($bob->id->value)?->amount->toDecimal())->toBe('30.00');
});

it('refuses entries that do not sum to zero', function (): void {
    $alice = wallet('100.00');
    $bob = wallet();

    post([Entry::from($alice->id, usd('30.00')), Entry::to($bob->id, usd('29.99'))], [$alice, $bob]);
})->throws(UnbalancedTransaction::class, 'sum to -0.01 instead of zero');

it('balances each currency on its own', function (): void {
    $usdWallet = wallet('10.00');
    $eurWallet = Account::restore(AccountId::generate(), AccountType::Wallet, Currency::of('EUR', 2), 'someone', Money::zero(Currency::of('EUR', 2)));

    // Ten dollars out, ten euros in: two currencies, neither of which balances.
    post([Entry::from($usdWallet->id, usd('10.00')), Entry::to($eurWallet->id, Money::parse('10.00', Currency::of('EUR', 2)))], [$usdWallet, $eurWallet]);
})->throws(UnbalancedTransaction::class);

it('refuses an overdraft and names the shortfall', function (): void {
    $alice = wallet('10.00');
    $bob = wallet();

    post([Entry::from($alice->id, usd('10.01')), Entry::to($bob->id, usd('10.01'))], [$alice, $bob]);
})->throws(InsufficientFunds::class, 'has 10.00 USD, 10.01 USD requested');

it('lets only the external account go below zero', function (): void {
    $external = Account::open(AccountId::generate(), AccountType::External, Currency::of('USD', 2));
    $alice = wallet();

    post([Entry::from($external->id, usd('50.00')), Entry::to($alice->id, usd('50.00'))], [$external, $alice], 'deposit');

    expect($external->balance()->toDecimal())->toBe('-50.00')
        ->and($alice->balance()->toDecimal())->toBe('50.00');
});

it('refuses malformed transactions', function (Closure $entries): void {
    $alice = wallet('100.00');
    $bob = wallet();

    post($entries($alice, $bob), [$alice, $bob]);
})->throws(InvalidTransaction::class)->with([
    'one entry' => fn(Account $a): array => [Entry::from($a->id, usd('1.00'))],
    'no entries' => fn(): array => [],
    'a zero entry' => fn(Account $a, Account $b): array => [Entry::from($a->id, usd('0')), Entry::to($b->id, usd('0'))],
    'the same account twice' => fn(Account $a): array => [Entry::from($a->id, usd('1.00')), Entry::to($a->id, usd('1.00'))],
]);

it('refuses an entry in another currency than its account', function (): void {
    $alice = wallet('100.00');
    $bob = Account::open(AccountId::generate(), AccountType::Wallet, Currency::of('EUR', 2), 'bob');
    $eur = Money::parse('1.00', Currency::of('EUR', 2));

    post([Entry::from($alice->id, $eur), Entry::to($bob->id, $eur)], [$alice, $bob]);
})->throws(CurrencyMismatch::class);

it('fingerprints what a request asks for, not how it lists it', function (): void {
    $a = AccountId::generate();
    $b = AccountId::generate();
    $out = Entry::from($a, usd('1.00'));
    $in = Entry::to($b, usd('1.00'));

    expect(Transaction::fingerprint('transfer', [$out, $in], null))
        ->toBe(Transaction::fingerprint('transfer', [$in, $out], null))
        ->not->toBe(Transaction::fingerprint('transfer', [$out, $in], 'order-1'))
        ->not->toBe(Transaction::fingerprint('transfer', [Entry::from($a, usd('2.00')), Entry::to($b, usd('2.00'))], null));
});
