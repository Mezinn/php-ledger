<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence;

use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;
use DateTimeImmutable;
use UnexpectedValueException;

/**
 * Typed reads of the loosely typed values a database row comes back with.
 */
final class Row
{
    /**
     * @param array<string, mixed> $row
     */
    public static function string(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        if (!is_string($value)) {
            throw new UnexpectedValueException(sprintf('Column "%s" is not a string.', $column));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableString(array $row, string $column): ?string
    {
        return ($row[$column] ?? null) === null ? null : self::string($row, $column);
    }

    public static function int(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        throw new UnexpectedValueException('Expected an integer from the database.');
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function money(array $row, string $amountColumn, string $currencyColumn = 'currency', string $scaleColumn = 'scale'): Money
    {
        return Money::ofMinor(
            self::string($row, $amountColumn),
            Currency::of(self::string($row, $currencyColumn), self::int($row[$scaleColumn] ?? null)),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function dateTime(array $row, string $column): DateTimeImmutable
    {
        return new DateTimeImmutable(self::string($row, $column));
    }

    public static function formatDateTime(DateTimeImmutable $value): string
    {
        return $value->format('Y-m-d H:i:s.uP');
    }
}
