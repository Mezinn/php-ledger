<?php

declare(strict_types=1);

use App\Portfolio\Application\GetProfitAndLossHandler;
use App\Portfolio\Application\RecordTrade;
use App\Portfolio\Application\RecordTradeHandler;
use App\Portfolio\Domain\Exception\InsufficientPosition;
use App\Rates\Application\RateCache;
use App\Rates\Application\SetRate;
use App\Rates\Application\SetRateHandler;
use App\Shared\Domain\Exception\IdempotencyKeyReused;

beforeEach(function (): void {
    $this->service(RateCache::class)->invalidate();
    $this->record = $this->service(RecordTradeHandler::class);
    $this->pnl = $this->service(GetProfitAndLossHandler::class);
    $this->trade = fn(string $side, string $btc, string $usdt, string $at, string $fee = '0', ?string $key = null) => ($this->record)(new RecordTrade(
        $key === null ? self::key() : App\Shared\Domain\IdempotencyKey::fromString($key),
        'trader-1',
        $side,
        'BTC',
        'USDT',
        $btc,
        $usdt,
        $fee,
        executedAt: new DateTimeImmutable($at),
    ));
});

it('reports FIFO positions, results and fees, valued at the current cross rate', function (): void {
    ($this->trade)('buy', '1', '30000', '2026-11-01', fee: '30');
    ($this->trade)('buy', '1', '40000', '2026-11-02', fee: '40');
    ($this->trade)('sell', '1.5', '75000', '2026-11-03', fee: '75');

    $set = $this->service(SetRateHandler::class);
    $set(new SetRate('BTC', 'USDT', '60000'));
    $set(new SetRate('USDT', 'USD', '1'));
    $set(new SetRate('EUR', 'USD', '1.25'));

    $report = ($this->pnl)('trader-1', 'EUR');
    $position = $report->positions[0];

    // Sold 1.5: all of lot one (30,030) and half of lot two (20,020) for 74,925 after the fee.
    expect($position->pair)->toBe('BTC/USDT')
        ->and($position->quantity->toDecimal())->toBe('0.50000000')
        ->and($position->costBasis->toDecimal())->toBe('20020.000000')
        ->and($position->realised->toDecimal())->toBe('24875.000000')
        ->and($position->fees->toDecimal())->toBe('145.000000')
        ->and($position->marketValue?->toDecimal())->toBe('30000.000000')
        ->and($position->unrealised?->toDecimal())->toBe('9980.000000')
        // USDT → USD → EUR at 1 / 1.25.
        ->and($report->realised?->toDecimal())->toBe('19900.00')
        ->and($report->unrealised?->toDecimal())->toBe('7984.00')
        ->and($report->fees?->toDecimal())->toBe('116.00')
        ->and($report->missingRates)->toBe([]);
});

it('leaves values out, and says why, when a rate is missing', function (): void {
    ($this->trade)('buy', '1', '30000', '2026-11-01');

    $report = ($this->pnl)('trader-1', 'EUR');

    expect($report->positions[0]->unrealised)->toBeNull()
        ->and($report->realised)->toBeNull()
        ->and($report->missingRates)->toBe(['BTC/USDT', 'USDT/EUR']);
});

it('refuses a sell the position could not cover at its execution time', function (): void {
    ($this->trade)('buy', '1', '30000', '2026-11-05');

    // Booked late but executed before the buy: at that moment there was nothing to sell.
    ($this->trade)('sell', '0.5', '15000', '2026-11-04');
})->throws(InsufficientPosition::class);

it('records a trade once per key', function (): void {
    $first = ($this->trade)('buy', '1', '30000', '2026-11-01', key: 'trade-key-1');
    $again = ($this->trade)('buy', '1', '30000', '2026-11-01', key: 'trade-key-1');

    expect($again->replayed)->toBeTrue()
        ->and($again->trade->id)->toBe($first->trade->id)
        ->and(fn() => ($this->trade)('buy', '2', '60000', '2026-11-01', key: 'trade-key-1'))->toThrow(IdempotencyKeyReused::class);
});
