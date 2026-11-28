<?php

declare(strict_types=1);

use App\Portfolio\Domain\Exception\InsufficientPosition;
use App\Portfolio\Domain\Exception\InvalidTrade;
use App\Portfolio\Domain\Portfolio;
use App\Portfolio\Domain\Position;
use App\Portfolio\Domain\Side;
use App\Portfolio\Domain\Trade;
use App\Portfolio\Domain\TradeId;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;
use Brick\Math\BigDecimal;

function trade(Side $side, string $btc, string $usdt, string $fee = '0', string $feeIn = 'USDT', string $at = '2026-11-01'): Trade
{
    $btcCurrency = Currency::of('BTC', 8);
    $usdtCurrency = Currency::of('USDT', 6);

    return Trade::of(
        TradeId::generate(),
        'trader-1',
        $side,
        Money::parse($btc, $btcCurrency),
        Money::parse($usdt, $usdtCurrency),
        Money::parse($fee, $feeIn === 'BTC' ? $btcCurrency : $usdtCurrency),
        new DateTimeImmutable($at),
    );
}

function position(Trade ...$trades): Position
{
    $positions = Portfolio::replay(array_values($trades))->positions();

    return $positions['BTC/USDT'];
}

it('sells the oldest lots first', function (): void {
    $position = position(
        trade(Side::Buy, '1', '30000'),
        trade(Side::Buy, '1', '40000'),
        trade(Side::Sell, '1', '50000'),
    );

    // FIFO sells the 30,000 lot: 20,000 realised. The 40,000 lot is what's left.
    expect($position->realised()->toDecimal())->toBe('20000.000000')
        ->and($position->quantity()->toDecimal())->toBe('1.00000000')
        ->and($position->costBasis()->toDecimal())->toBe('40000.000000');
});

it('splits a lot on a partial sale and keeps the exact rest of its cost', function (): void {
    $position = position(
        trade(Side::Buy, '0.3', '10000'),
        trade(Side::Sell, '0.1', '4000'),
    );

    // A third of 10,000 is 3,333.333333(3): the sale takes the rounded share, the lot keeps
    // exactly the rest, so nothing is lost: 3333.333333 + 6666.666667 = 10000.
    expect($position->realised()->toDecimal())->toBe('666.666667')
        ->and($position->costBasis()->toDecimal())->toBe('6666.666667');
});

it('loses no minor unit of cost to rounding, however a position is sold off', function (): void {
    $trades = [trade(Side::Buy, '1', '10000.000001')];

    for ($i = 0; $i < 7; ++$i) {
        $trades[] = trade(Side::Sell, '0.13', '1300');
    }

    $trades[] = trade(Side::Sell, '0.09', '900');
    $position = position(...$trades);

    // Proceeds 7 × 1,300 + 900 = 10,000; cost 10,000.000001; realised must be exactly -0.000001.
    expect($position->quantity()->isZero())->toBeTrue()
        ->and($position->costBasis()->isZero())->toBeTrue()
        ->and($position->realised()->toDecimal())->toBe('-0.000001');
});

it('adds a quote fee to the cost of a buy and takes it from the proceeds of a sale', function (): void {
    $position = position(
        trade(Side::Buy, '1', '30000', fee: '30'),
        trade(Side::Sell, '1', '33000', fee: '33'),
    );

    expect($position->realised()->toDecimal())->toBe('2937.000000')
        ->and($position->fees()->toDecimal())->toBe('63.000000');
});

it('takes an asset fee from what a buy delivers and adds it to what a sale gives up', function (): void {
    $position = position(
        trade(Side::Buy, '1', '30000', fee: '0.001', feeIn: 'BTC'),
    );

    expect($position->quantity()->toDecimal())->toBe('0.99900000')
        ->and($position->costBasis()->toDecimal())->toBe('30000.000000')
        // The fee is valued at the trade's own price: 0.001 × 30,000.
        ->and($position->fees()->toDecimal())->toBe('30.000000');
});

it('values what is held at the current price', function (): void {
    $position = position(
        trade(Side::Buy, '0.5', '30000'),
        trade(Side::Buy, '0.5', '35000'),
        trade(Side::Sell, '0.25', '17500'),
    );

    // Left: 0.25 of the first lot (15,000) and the second lot (35,000), at 68,000.50 each.
    expect($position->marketValue(BigDecimal::of('68000.50'))->toDecimal())->toBe('51000.375000')
        ->and($position->unrealised(BigDecimal::of('68000.50'))->toDecimal())->toBe('1000.375000')
        ->and($position->realised()->toDecimal())->toBe('2500.000000');
});

it('does not sell what is not held', function (): void {
    position(trade(Side::Buy, '1', '30000'), trade(Side::Sell, '1.00000001', '30000'));
})->throws(InsufficientPosition::class);

it('counts an asset fee on a sale against the position', function (): void {
    position(trade(Side::Buy, '1', '30000'), trade(Side::Sell, '1', '30000', fee: '0.0001', feeIn: 'BTC'));
})->throws(InsufficientPosition::class);

it('refuses a fee in a third currency', function (): void {
    Trade::of(
        TradeId::generate(),
        'trader-1',
        Side::Buy,
        Money::parse('1', Currency::of('BTC', 8)),
        Money::parse('30000', Currency::of('USDT', 6)),
        Money::parse('1', Currency::of('EUR', 2)),
        new DateTimeImmutable(),
    );
})->throws(InvalidTrade::class);
