<?php

declare(strict_types=1);

use App\Rates\Domain\CrossRateCalculator;
use App\Rates\Domain\Exception\InvalidRate;
use App\Rates\Domain\Exception\RateNotAvailable;
use App\Rates\Domain\ExchangeRate;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;
use Brick\Math\BigDecimal;

function currency(string $code): Currency
{
    return Currency::of($code, match ($code) {
        'BTC' => 8,
        'USDT' => 6,
        'ETH' => 18,
        default => 2,
    });
}

function quote(string $base, string $quote, string $rate, string $asOf = '2026-11-28 12:00:00'): ExchangeRate
{
    return ExchangeRate::of(currency($base), currency($quote), BigDecimal::of($rate), new DateTimeImmutable($asOf));
}

beforeEach(function (): void {
    $this->now = new DateTimeImmutable('2026-11-28 12:05:00');
    $this->calculator = new CrossRateCalculator();
    $this->quotes = [
        quote('BTC', 'USDT', '64000.50', '2026-11-28 12:00:00'),
        quote('USDT', 'USD', '0.9995', '2026-11-28 11:59:00'),
        quote('EUR', 'USD', '1.08', '2026-11-28 11:00:00'),
        quote('USD', 'PLN', '4.02'),
        quote('ETH', 'BTC', '0.052'),
    ];
});

it('uses a direct quote as it is', function (): void {
    $rate = $this->calculator->rate(currency('BTC'), currency('USDT'), $this->quotes, $this->now);

    expect($rate->rate->rate->toString())->toBe('64000.500000000000000000')
        ->and($rate->path)->toBe(['BTC', 'USDT']);
});

it('inverts a quote when asked the other way round', function (): void {
    $rate = $this->calculator->rate(currency('USD'), currency('EUR'), $this->quotes, $this->now);

    // 1 / 1.08 = 0.925925925925925925925...
    expect($rate->rate->rate->toString())->toBe('0.925925925925925926')
        ->and($rate->path)->toBe(['USD', 'EUR']);
});

it('chains quotes through the shortest path and rounds once at the end', function (): void {
    $rate = $this->calculator->rate(currency('BTC'), currency('EUR'), $this->quotes, $this->now);

    // 64000.50 × 0.9995 / 1.08
    $expected = BigDecimal::of('64000.50')->multipliedBy('0.9995')->dividedBy('1.08', 18, Brick\Math\RoundingMode::HalfEven);

    expect($rate->path)->toBe(['BTC', 'USDT', 'USD', 'EUR'])
        ->and($rate->rate->rate->toString())->toBe($expected->toString());
});

it('is as old as its oldest input', function (): void {
    $rate = $this->calculator->rate(currency('BTC'), currency('EUR'), $this->quotes, $this->now);

    expect($rate->rate->asOf->format('H:i'))->toBe('11:00');
});

it('gives the same path for the same quotes, whatever their order', function (): void {
    $shuffled = array_reverse($this->quotes);

    expect($this->calculator->rate(currency('ETH'), currency('USD'), $shuffled, $this->now)->path)
        ->toBe($this->calculator->rate(currency('ETH'), currency('USD'), $this->quotes, $this->now)->path);
});

it('gives up beyond the hop limit rather than chaining many stale quotes', function (): void {
    // ETH → BTC → USDT → USD → EUR is four conversions.
    (new CrossRateCalculator(maxHops: 3))->rate(currency('ETH'), currency('EUR'), $this->quotes, $this->now);
})->throws(RateNotAvailable::class);

it('reports pairs no quotes connect', function (): void {
    $this->calculator->rate(currency('UAH'), currency('USD'), $this->quotes, $this->now);
})->throws(RateNotAvailable::class, 'No quotes connect UAH to USD');

it('converts money at a rate into the minor units of the quote currency', function (): void {
    $rate = $this->calculator->rate(currency('BTC'), currency('USDT'), $this->quotes, $this->now)->rate;

    expect($rate->convert(Money::parse('0.00012345', currency('BTC')))->toDecimal())->toBe('7.900862');
});

it('refuses rates that are not positive or name one currency twice', function (string $base, string $quote, string $rate): void {
    quote($base, $quote, $rate);
})->throws(InvalidRate::class)->with([['BTC', 'USD', '0'], ['BTC', 'USD', '-1'], ['USD', 'USD', '1']]);
