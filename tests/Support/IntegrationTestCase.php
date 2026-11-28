<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Ledger\Application\MoveMoney\Deposit;
use App\Ledger\Application\MoveMoney\MoveMoneyHandler;
use App\Ledger\Application\OpenAccount\OpenAccount;
use App\Ledger\Application\OpenAccount\OpenAccountHandler;
use App\Ledger\Application\View\GetAccountHandler;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;
use Doctrine\DBAL\Connection;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Real Postgres and Redis, the real container, no mocks. Each test starts from the seeded schema.
 */
abstract class IntegrationTestCase extends KernelTestCase
{
    public static function key(): IdempotencyKey
    {
        return IdempotencyKey::fromString('test-' . Uuid::v4()->toRfc4122());
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    public function service(string $id): object
    {
        $service = self::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new LogicException(sprintf('Service %s is not a %s.', get_debug_type($service), $id));
        }

        return $service;
    }

    public function connection(): Connection
    {
        return $this->service(Connection::class);
    }

    public function wallet(string $currency = 'USD', ?string $deposit = null, string $owner = 'alice'): AccountId
    {
        $account = AccountId::fromString(($this->service(OpenAccountHandler::class))(
            new OpenAccount(self::key(), $owner, $currency),
        )->account->id);

        if ($deposit !== null) {
            $this->service(MoveMoneyHandler::class)->deposit(new Deposit(self::key(), $account, $deposit));
        }

        return $account;
    }

    public function balance(AccountId $account): string
    {
        return ($this->service(GetAccountHandler::class))($account)->balance->toDecimal();
    }
    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        Database::reset($this->connection());
    }
}
