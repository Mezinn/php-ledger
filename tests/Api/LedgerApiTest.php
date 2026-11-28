<?php

declare(strict_types=1);

beforeEach(function (): void {
    $this->open = function (string $owner, string $currency = 'USD'): string {
        $id = self::json($this->write('POST', '/accounts', ['owner' => $owner, 'currency' => $currency]))['id'] ?? null;

        return is_string($id) ? $id : throw new LogicException('No account id.');
    };
});

it('opens an account, takes a deposit, transfers and shows the history', function (): void {
    $alice = ($this->open)('alice');
    $bob = ($this->open)('bob');

    $deposit = $this->write('POST', '/deposits', ['account' => $alice, 'amount' => '100.00', 'reference' => 'bank-ref-1']);
    $transfer = $this->write('POST', '/transfers', ['from' => $alice, 'to' => $bob, 'amount' => '25.50', 'fee' => '0.25']);

    expect($deposit->getStatusCode())->toBe(201)
        ->and($transfer->getStatusCode())->toBe(201)
        ->and(self::json($transfer)['postings'])->toHaveCount(3)
        ->and(self::json($this->request('GET', '/accounts/' . $alice))['balance'])->toBe(['amount' => '74.25', 'currency' => 'USD']);

    $history = self::json($this->request('GET', '/accounts/' . $alice . '/history?limit=1'));

    expect($history['data'][0]['kind'] ?? null)->toBe('transfer')
        ->and($history['data'][0]['amount'] ?? null)->toBe(['amount' => '-25.75', 'currency' => 'USD'])
        ->and($history['next_before'])->toBeInt();
});

it('answers a repeated request with the original response and says it was replayed', function (): void {
    $alice = ($this->open)('alice');
    $key = self::key();

    $first = $this->request('POST', '/deposits', ['account' => $alice, 'amount' => '10.00'], $key);
    $again = $this->request('POST', '/deposits', ['account' => $alice, 'amount' => '10.00'], $key);
    $other = $this->request('POST', '/deposits', ['account' => $alice, 'amount' => '11.00'], $key);

    expect($again->getStatusCode())->toBe(200)
        ->and($again->headers->get('Idempotent-Replayed'))->toBe('true')
        ->and(self::json($again))->toBe(self::json($first))
        ->and($other->getStatusCode())->toBe(409)
        ->and(self::json($this->request('GET', '/accounts/' . $alice))['balance'])->toBe(['amount' => '10.00', 'currency' => 'USD']);
});

it('refuses a write without an idempotency key', function (): void {
    $response = $this->request('POST', '/accounts', ['owner' => 'alice', 'currency' => 'USD']);

    expect($response->getStatusCode())->toBe(400)
        ->and($response->headers->get('Content-Type'))->toBe('application/problem+json')
        ->and(self::json($response)['detail'])->toContain('Idempotency-Key');
});

it('answers errors as problem documents with the right status', function (string $method, string $uri, ?array $body, int $status, string $detail): void {
    $alice = ($this->open)('alice');
    $uri = str_replace('{alice}', $alice, $uri);
    $body = $body === null ? null : json_decode(str_replace('{alice}', $alice, json_encode($body, JSON_THROW_ON_ERROR)), true, 512, JSON_THROW_ON_ERROR);

    $response = $this->write($method, $uri, $body);

    expect($response->getStatusCode())->toBe($status)
        ->and(self::json($response)['status'] ?? null)->toBe($status)
        ->and((string) (self::json($response)['detail'] ?? ''))->toContain($detail);
})->with([
    'insufficient funds' => ['POST', '/withdrawals', ['account' => '{alice}', 'amount' => '1.00'], 422, 'has 0.00 USD, 1.00 USD requested'],
    'too many decimals' => ['POST', '/deposits', ['account' => '{alice}', 'amount' => '1.001'], 422, 'USD has 2 decimal places'],
    'amount as a JSON number' => ['POST', '/deposits', ['account' => '{alice}', 'amount' => 1.5], 422, ''],
    'unknown currency' => ['POST', '/accounts', ['owner' => 'bob', 'currency' => 'XYZ'], 422, 'Currency "XYZ" is not supported'],
    'missing field' => ['POST', '/deposits', ['amount' => '1.00'], 422, ''],
    'unknown account' => ['POST', '/deposits', ['account' => '0190d3a0-0000-7000-8000-000000000000', 'amount' => '1.00'], 404, 'does not exist'],
]);

it('lists the violations of a malformed request', function (): void {
    $response = $this->write('POST', '/transfers', ['from' => 'nope', 'to' => 'nope', 'amount' => '1']);

    expect($response->getStatusCode())->toBe(422)
        ->and(array_column(self::json($response)['violations'] ?? [], 'field'))->toBe(['from', 'to']);
});

it('reports health', function (): void {
    expect(self::json($this->request('GET', '/health')))->toBe(['status' => 'ok']);
});
