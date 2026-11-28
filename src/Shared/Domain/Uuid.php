<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\InvalidValue;
use Symfony\Component\Uid\Uuid as SymfonyUuid;

/**
 * Shared behaviour of the identifiers: UUID v7, so new rows land at the end of the primary key index.
 */
trait Uuid
{
    private function __construct(
        public readonly string $value,
    ) {}

    public static function generate(): self
    {
        return new self(SymfonyUuid::v7()->toRfc4122());
    }

    public static function fromString(string $value): self
    {
        if (!SymfonyUuid::isValid($value)) {
            throw new InvalidValue(sprintf('"%s" is not a UUID.', $value));
        }

        return new self(mb_strtolower($value));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function toString(): string
    {
        return $this->value;
    }
}
