<?php

declare(strict_types=1);

use App\Shared\Domain\Currency;
use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Domain\IdempotencyKey;

it('accepts fiat and crypto codes with their scale', function (): void {
    expect(Currency::of('USDT', 6)->scale)->toBe(6);
});

it('rejects bad codes and scales', function (string $code, int $scale): void {
    Currency::of($code, $scale);
})->throws(InvalidValue::class)->with([['usd', 2], ['U', 2], ['USD', -1], ['ETH', 19], ['1INCH', 18]]);

it('takes idempotency keys of 8 to 128 printable characters', function (string $key, bool $valid): void {
    if (!$valid) {
        $this->expectException(InvalidValue::class);
    }

    expect(IdempotencyKey::fromString($key)->value)->toBe($key);
})->with([
    ['order-42-payment', true],
    ['short', false],
    ['has a space', false],
    [str_repeat('k', 128), true],
    [str_repeat('k', 129), false],
]);
