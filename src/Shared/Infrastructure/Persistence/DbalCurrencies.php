<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence;

use App\Shared\Application\Currencies;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Exception\UnknownCurrency;
use Doctrine\DBAL\Connection;

/**
 * Currencies change with a migration, not at runtime, so one read per process is enough.
 */
final class DbalCurrencies implements Currencies
{
    /** @var array<string, Currency>|null */
    private ?array $currencies = null;

    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function get(string $code): Currency
    {
        if ($this->currencies === null) {
            $this->currencies = [];

            foreach ($this->connection->fetchAllKeyValue('SELECT code, scale FROM currencies') as $known => $scale) {
                $this->currencies[(string) $known] = Currency::of((string) $known, Row::int($scale));
            }
        }

        return $this->currencies[$code] ?? throw new UnknownCurrency($code);
    }
}
