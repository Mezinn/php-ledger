<?php

declare(strict_types=1);

beforeEach(function (): void {
    $open = function (string $owner): string {
        $id = self::json($this->write('POST', '/accounts', ['owner' => $owner, 'currency' => 'USDT']))['id'] ?? null;

        return is_string($id) ? $id : throw new LogicException('No account id.');
    };

    $this->seller = $open('seller');
    $this->buyer = $open('buyer');
    $this->write('POST', '/deposits', ['account' => $this->seller, 'amount' => '1000']);
});

it('runs a deal through escrow: open, dispute, resolve', function (): void {
    $opened = $this->write('POST', '/holds', ['deal' => 'p2p-1001', 'seller' => $this->seller, 'buyer' => $this->buyer, 'amount' => '250', 'fee' => '1.25']);
    $id = self::json($opened)['id'] ?? '';

    expect($opened->getStatusCode())->toBe(201)
        ->and(self::json($opened)['status'])->toBe('open');

    $this->write('POST', "/holds/{$id}/dispute");
    $tooEarly = $this->write('POST', "/holds/{$id}/release");
    $resolved = $this->write('POST', "/holds/{$id}/resolve", ['winner' => 'buyer']);

    expect($tooEarly->getStatusCode())->toBe(409)
        ->and(self::json($resolved)['status'])->toBe('released')
        ->and(array_column(self::json($resolved)['history'], 'action'))->toBe(['opened', 'disputed', 'resolved_for_buyer'])
        ->and(self::json($this->request('GET', '/accounts/' . $this->buyer))['balance'])->toBe(['amount' => '248.750000', 'currency' => 'USDT']);
});

it('quotes cross rates and reports profit and loss in another currency', function (): void {
    $this->request('PUT', '/rates/BTC/USDT', ['rate' => '50000']);
    $this->request('PUT', '/rates/USDT/USD', ['rate' => '1']);
    $this->request('PUT', '/rates/EUR/USD', ['rate' => '1.25']);

    $rate = self::json($this->request('GET', '/rates/BTC/EUR'));

    expect($rate['rate'])->toBe('40000.000000000000000000')
        ->and($rate['path'])->toBe(['BTC', 'USDT', 'USD', 'EUR']);

    $this->write('POST', '/portfolios/desk-1/trades', ['side' => 'buy', 'asset' => 'BTC', 'quote' => 'USDT', 'quantity' => '0.2', 'total' => '9000', 'fee' => '9', 'executed_at' => '2026-11-20T10:00:00+00:00']);
    $this->write('POST', '/portfolios/desk-1/trades', ['side' => 'sell', 'asset' => 'BTC', 'quote' => 'USDT', 'quantity' => '0.1', 'total' => '4800', 'fee' => '4.8', 'executed_at' => '2026-11-21T10:00:00+00:00']);

    $pnl = self::json($this->request('GET', '/portfolios/desk-1/pnl?currency=EUR'));

    // Bought 0.2 for 9,009 with the fee. Sold half for 4,795.20 net against half the cost, 4,504.50:
    // realised 290.70. The other half is worth 5,000 at 50,000: unrealised 495.50.
    expect($pnl['positions'][0]['realised'])->toBe(['amount' => '290.700000', 'currency' => 'USDT'])
        ->and($pnl['positions'][0]['unrealised'])->toBe(['amount' => '495.500000', 'currency' => 'USDT'])
        ->and($pnl['total']['realised'])->toBe(['amount' => '232.56', 'currency' => 'EUR'])
        ->and($pnl['missing_rates'])->toBe([]);
});
