<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\InvalidValue;

/**
 * A currency or a crypto asset and the number of decimal places of its smallest unit.
 *
 * Not an enum: the set of currencies is data, and scales differ wildly (JPY 0, USD 2, BTC 8, ETH 18).
 */
final readonly class Currency
{
    public const int MAX_SCALE = 18;

    /**
     * @param int<0, 18> $scale
     */
    private function __construct(
        public string $code,
        public int $scale,
    ) {}

    public static function of(string $code, int $scale): self
    {
        if (preg_match('/^[A-Z][A-Z0-9]{1,9}$/', $code) !== 1) {
            throw new InvalidValue(sprintf('"%s" is not a currency code.', $code));
        }

        if ($scale < 0 || $scale > self::MAX_SCALE) {
            throw new InvalidValue(sprintf('The scale of %s must be between 0 and %d, got %d.', $code, self::MAX_SCALE, $scale));
        }

        return new self($code, $scale);
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code && $this->scale === $other->scale;
    }
}
