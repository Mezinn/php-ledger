<?php

declare(strict_types=1);

use App\Rates\Application\GetRateHandler;
use App\Rates\Application\RateCache;
use App\Rates\Application\SetRate;
use App\Rates\Application\SetRateHandler;
use App\Rates\Domain\Exception\RateNotAvailable;
use Predis\ClientInterface;

beforeEach(function (): void {
    $this->service(RateCache::class)->invalidate();
    $this->set = $this->service(SetRateHandler::class);
    $this->get = $this->service(GetRateHandler::class);
    ($this->set)(new SetRate('BTC', 'USDT', '64000.50'));
    ($this->set)(new SetRate('USDT', 'USD', '0.9995'));
    ($this->set)(new SetRate('EUR', 'USD', '1.08'));
});

it('derives a cross rate and serves it from Redis afterwards', function (): void {
    $first = ($this->get)('BTC', 'EUR');

    // Behind the cache's back: the next read must still be the cached value.
    $this->connection()->executeStatement("UPDATE exchange_rates SET rate = 1 WHERE base = 'EUR'");
    $cached = ($this->get)('BTC', 'EUR');

    expect($first->path)->toBe(['BTC', 'USDT', 'USD', 'EUR'])
        ->and($cached->rate->rate->toString())->toBe($first->rate->rate->toString())
        ->and($cached->rate->asOf->getTimestamp())->toBe($first->rate->asOf->getTimestamp());
});

it('drops every cached cross rate when any quote changes', function (): void {
    $before = ($this->get)('BTC', 'EUR')->rate->rate;

    ($this->set)(new SetRate('EUR', 'USD', '1.10'));
    $after = ($this->get)('BTC', 'EUR')->rate->rate;

    expect($after->isLessThan($before))->toBeTrue();
});

it('replaces a quote given the other way round instead of keeping two', function (): void {
    ($this->set)(new SetRate('USD', 'EUR', '0.9'));

    expect($this->connection()->fetchAllAssociative("SELECT base, quote FROM exchange_rates WHERE 'EUR' IN (base, quote)"))
        ->toBe([['base' => 'USD', 'quote' => 'EUR']])
        ->and(($this->get)('EUR', 'USD')->rate->rate->toString())->toBe('1.111111111111111111');
});

it('treats a corrupted cache entry as a miss', function (): void {
    ($this->get)('BTC', 'USD');
    $redis = $this->service(ClientInterface::class);

    foreach ($redis->keys('rates:*:BTC:USD') as $key) {
        $redis->executeRaw(['SET', (string) $key, 'not json']);
    }

    expect(($this->get)('BTC', 'USD')->path)->toBe(['BTC', 'USDT', 'USD']);
});

it('says so when no quotes connect two currencies', function (): void {
    ($this->get)('UAH', 'EUR');
})->throws(RateNotAvailable::class);
