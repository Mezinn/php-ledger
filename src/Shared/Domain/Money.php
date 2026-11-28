<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\CurrencyMismatch;
use App\Shared\Domain\Exception\InvalidValue;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * An amount in the smallest unit of its currency: cents, satoshi, wei.
 *
 * The amount is an arbitrary-precision integer. A PHP int would overflow at about 9.22 ETH
 * in wei, and a float can't hold 0.1 exactly, so neither is used for money anywhere.
 * Rounding happens only where a rate or a ratio is applied, and the caller names the mode.
 */
final readonly class Money
{
    private function __construct(
        public BigInteger $minor,
        public Currency $currency,
    ) {}

    public static function ofMinor(BigInteger|int|string $minor, Currency $currency): self
    {
        try {
            return new self(BigInteger::of($minor), $currency);
        } catch (MathException) {
            throw new InvalidValue(sprintf('"%s" is not a whole number of minor units.', is_string($minor) ? $minor : (string) $minor));
        }
    }

    /**
     * Parses a decimal amount such as "10.50". More decimals than the currency has is an error,
     * not a rounding: "0.001" USD was never a valid amount.
     */
    public static function parse(string $amount, Currency $currency): self
    {
        if (preg_match('/^-?\d{1,38}(\.\d{1,18})?$/', $amount) !== 1) {
            throw new InvalidValue(sprintf('"%s" is not a decimal amount.', $amount));
        }

        try {
            $minor = BigDecimal::of($amount)->toScale($currency->scale)->withPointMovedRight($currency->scale)->toBigInteger();
        } catch (MathException) {
            throw new InvalidValue(sprintf('%s has %d decimal places, "%s" has more.', $currency->code, $currency->scale, $amount));
        }

        return new self($minor, $currency);
    }

    public static function zero(Currency $currency): self
    {
        return new self(BigInteger::zero(), $currency);
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor->plus($other->minor), $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor->minus($other->minor), $this->currency);
    }

    public function negated(): self
    {
        return new self($this->minor->negated(), $this->currency);
    }

    public function abs(): self
    {
        return new self($this->minor->abs(), $this->currency);
    }

    /**
     * Converts at a rate (units of the target per unit of this currency) and rounds half to even
     * to a whole minor unit of the target. Half-even keeps rounding unbiased over many conversions.
     */
    public function convertedAt(BigDecimal $rate, Currency $target): self
    {
        $minor = $this->toDecimalNumber()
            ->multipliedBy($rate)
            ->withPointMovedRight($target->scale)
            ->toScale(0, RoundingMode::HalfEven)
            ->toBigInteger();

        return new self($minor, $target);
    }

    public function isZero(): bool
    {
        return $this->minor->isZero();
    }

    public function isPositive(): bool
    {
        return $this->minor->isPositive();
    }

    public function isNegative(): bool
    {
        return $this->minor->isNegative();
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->minor->compareTo($other->minor);
    }

    public function isLessThan(self $other): bool
    {
        return $this->compareTo($other) < 0;
    }

    public function equals(self $other): bool
    {
        return $this->currency->equals($other->currency) && $this->minor->isEqualTo($other->minor);
    }

    /**
     * The amount as a decimal string with exactly the currency's scale: "10.50", "0.00010000".
     */
    public function toDecimal(): string
    {
        return BigDecimal::ofUnscaledValue($this->minor, $this->currency->scale)->toString();
    }

    public function toDecimalNumber(): BigDecimal
    {
        return BigDecimal::ofUnscaledValue($this->minor, $this->currency->scale);
    }

    public function minorAsString(): string
    {
        return $this->minor->toString();
    }

    private function assertSameCurrency(self $other): void
    {
        if (!$this->currency->equals($other->currency)) {
            throw new CurrencyMismatch($this->currency, $other->currency);
        }
    }
}
