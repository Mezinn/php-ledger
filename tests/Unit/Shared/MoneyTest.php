<?php

declare(strict_types=1);

use App\Shared\Domain\Currency;
use App\Shared\Domain\Exception\CurrencyMismatch;
use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Domain\Money;
use Brick\Math\BigDecimal;

beforeEach(function (): void {
    $this->usd = Currency::of('USD', 2);
    $this->eth = Currency::of('ETH', 18);
});

it('parses decimal amounts into minor units', function (string $amount, string $minor): void {
    expect(Money::parse($amount, $this->usd)->minorAsString())->toBe($minor);
})->with([
    ['10.50', '1050'],
    ['10.5', '1050'],
    ['10', '1000'],
    ['0.01', '1'],
    ['-3.20', '-320'],
]);

it('refuses amounts with more decimals than the currency has instead of rounding them', function (): void {
    Money::parse('0.001', $this->usd);
})->throws(InvalidValue::class, 'USD has 2 decimal places');

it('refuses things that are not decimal amounts', function (string $amount): void {
    Money::parse($amount, $this->usd);
})->throws(InvalidValue::class)->with(['', '1e3', '1,5', '.5', 'NaN', '1.2.3', ' 1']);

it('holds amounts far beyond a 64-bit integer', function (): void {
    // 1,000,000 ETH in wei is 10^24, about 10^5 times PHP_INT_MAX.
    $million = Money::parse('1000000', $this->eth);

    expect($million->minorAsString())->toBe('1000000000000000000000000')
        ->and($million->plus($million)->toDecimal())->toBe('2000000.000000000000000000');
});

it('adds and subtracts exactly where floats would drift', function (): void {
    $sum = Money::zero($this->usd);

    for ($i = 0; $i < 10; ++$i) {
        $sum = $sum->plus(Money::parse('0.10', $this->usd));
    }

    expect($sum->equals(Money::parse('1.00', $this->usd)))->toBeTrue()
        ->and($sum->minus(Money::parse('0.30', $this->usd))->toDecimal())->toBe('0.70');
});

it('never mixes currencies', function (): void {
    Money::parse('1', $this->usd)->plus(Money::parse('1', Currency::of('EUR', 2)));
})->throws(CurrencyMismatch::class);

it('converts at a rate, rounding half to even', function (string $amount, string $rate, string $expected): void {
    expect(Money::parse($amount, $this->usd)->convertedAt(BigDecimal::of($rate), Currency::of('EUR', 2))->toDecimal())->toBe($expected);
})->with([
    'plain' => ['100.00', '0.92', '92.00'],
    'half rounds to even, down' => ['0.25', '0.5', '0.12'],
    'half rounds to even, up' => ['0.35', '0.5', '0.18'],
    'negative amounts mirror' => ['-0.25', '0.5', '-0.12'],
]);

it('formats with exactly the scale of the currency', function (): void {
    expect(Money::ofMinor(1, Currency::of('BTC', 8))->toDecimal())->toBe('0.00000001')
        ->and(Money::ofMinor(5, Currency::of('JPY', 0))->toDecimal())->toBe('5');
});
