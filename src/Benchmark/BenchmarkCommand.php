<?php

declare(strict_types=1);

namespace App\Benchmark;

use App\Escrow\Application\OpenHold;
use App\Escrow\Application\OpenHoldHandler;
use App\Escrow\Application\SettleHold;
use App\Escrow\Application\SettleHoldHandler;
use App\Escrow\Domain\HoldId;
use App\Ledger\Application\MoveMoney\Deposit;
use App\Ledger\Application\MoveMoney\MoveMoneyHandler;
use App\Ledger\Application\MoveMoney\Transfer;
use App\Ledger\Application\OpenAccount\OpenAccount;
use App\Ledger\Application\OpenAccount\OpenAccountHandler;
use App\Shared\Application\Reconciler;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Infrastructure\Process\Parallel;
use Closure;
use Doctrine\DBAL\Connection;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

/**
 * Throughput and latency of the write paths against the running Postgres, with real parallel
 * writers. Every operation goes through the same use case the HTTP API calls; with --http the
 * last scenario goes through nginx and php-fpm as well.
 */
#[AsCommand(name: 'ledger:benchmark', description: 'Measure transfer and escrow throughput and latency with parallel writers')]
final readonly class BenchmarkCommand
{
    public function __construct(
        private OpenAccountHandler $openAccount,
        private MoveMoneyHandler $money,
        private OpenHoldHandler $openHold,
        private SettleHoldHandler $settleHold,
        private Reconciler $reconciler,
        private Parallel $parallel,
        private Connection $connection,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Parallel writers')]
        int $workers = 8,
        #[Option('Operations per scenario, split across the writers')]
        int $operations = 4000,
        #[Option('Wallets to spread transfers over')]
        int $wallets = 1000,
        #[Option('Base URL of the API for the HTTP scenario, e.g. http://nginx')]
        string $http = '',
        #[Option('Write the results as Markdown to this file')]
        string $output = '',
    ): int {
        $run = mb_substr(Uuid::v4()->toRfc4122(), 0, 8);
        $io->writeln(sprintf('Opening and funding %d wallets…', $wallets + 1));
        $accounts = $this->fundedWallets($run, $wallets);
        $merchant = $this->wallet($run, 'merchant', '0');
        $perWorker = max(1, (int) ($operations / $workers));

        $scenarios = [
            'Transfer, 1 writer' => [1, $this->transfers($run . '-seq', $accounts, null, null)],
            sprintf('Transfer between %s wallets, %d %s', number_format($wallets), $workers, $workers === 1 ? 'writer' : 'writers') => [$workers, $this->transfers($run . '-spread', $accounts, null, null)],
            sprintf('Transfer with a fee (one fee account per currency), %d %s', $workers, $workers === 1 ? 'writer' : 'writers') => [$workers, $this->transfers($run . '-fee', $accounts, null, '0.01')],
            sprintf('Transfer into one hot wallet, %d %s', $workers, $workers === 1 ? 'writer' : 'writers') => [$workers, $this->transfers($run . '-hot', $accounts, $merchant, null)],
            sprintf('Escrow: open a hold and release it, %d %s', $workers, $workers === 1 ? 'writer' : 'writers') => [$workers, $this->escrow($run, $accounts)],
        ];

        if ($http !== '') {
            $scenarios[sprintf('Transfer over HTTP (nginx, php-fpm), %d %s', $workers, $workers === 1 ? 'client' : 'clients')] = [$workers, $this->httpTransfers($run, $http, $accounts)];
        }

        $rows = [];

        foreach ($scenarios as $name => [$writers, $operation]) {
            $io->writeln(sprintf('%s…', $name));
            $rows[] = [$name, ...$this->measure($writers, $writers === 1 ? min($perWorker, 1000) : $perWorker, $operation)];
        }

        $started = hrtime(true);
        $discrepancies = $this->reconciler->discrepancies();
        $reconcileMs = (hrtime(true) - $started) / 1e6;

        if ($discrepancies !== []) {
            $io->error(['The books do not reconcile after the benchmark:', ...$discrepancies]);

            return Command::FAILURE;
        }

        $report = $this->report($rows, $reconcileMs, $workers);
        $io->writeln($report);

        if ($output !== '' && file_put_contents($output, $report) === false) {
            throw new RuntimeException(sprintf('Could not write %s.', $output));
        }

        return Command::SUCCESS;
    }

    /**
     * @param Closure(int $worker, int $i): void $operation
     *
     * @return array{int, float, float, float, float, float}
     */
    private function measure(int $writers, int $perWorker, Closure $operation): array
    {
        $started = hrtime(true);
        $results = $this->parallel->run($writers, static function (int $worker) use ($perWorker, $operation): array {
            $latencies = [];

            for ($i = 0; $i < $perWorker; ++$i) {
                $start = hrtime(true);
                $operation($worker, $i);
                $latencies[] = (hrtime(true) - $start) / 1e6;
            }

            return $latencies;
        });
        $seconds = (hrtime(true) - $started) / 1e9;

        $latencies = [];

        foreach ($results as $result) {
            foreach ($result as $latency) {
                $latencies[] = is_float($latency) || is_int($latency) ? (float) $latency : 0.0;
            }
        }

        sort($latencies);
        $count = count($latencies);
        $percentile = static fn(float $p): float => $latencies[max(0, (int) ceil($p * $count) - 1)] ?? 0.0;

        return [$count, $seconds, $count / $seconds, $percentile(0.50), $percentile(0.95), $percentile(0.99)];
    }

    /**
     * @param list<AccountId> $accounts
     *
     * @return Closure(int, int): void
     */
    private function transfers(string $run, array $accounts, ?AccountId $to, ?string $fee): Closure
    {
        $money = $this->money;
        $random = null;

        return static function (int $worker, int $i) use ($money, $accounts, $to, $fee, $run, &$random): void {
            $random ??= new Randomizer(new Mt19937($worker));
            [$from, $other] = self::pair($random, $accounts);

            $money->transfer(new Transfer(
                IdempotencyKey::fromString(sprintf('bench-%s-%d-%d', $run, $worker, $i)),
                $from,
                $to ?? $other,
                sprintf('0.%02d', $random->getInt(1, 99)),
                $fee,
            ));
        };
    }

    /**
     * @param list<AccountId> $accounts
     *
     * @return Closure(int, int): void
     */
    private function escrow(string $run, array $accounts): Closure
    {
        [$open, $settle] = [$this->openHold, $this->settleHold];
        $random = null;

        return static function (int $worker, int $i) use ($open, $settle, $accounts, $run, &$random): void {
            $random ??= new Randomizer(new Mt19937(1000 + $worker));
            [$from, $other] = self::pair($random, $accounts);
            $key = sprintf('bench-%s-hold-%d-%d', $run, $worker, $i);

            $hold = $open(new OpenHold(IdempotencyKey::fromString($key . '-open'), $key, $from, $other, '0.50', '0.01'))->hold;
            $settle(SettleHold::release(IdempotencyKey::fromString($key . '-release'), HoldId::fromString($hold->id)));
        };
    }

    /**
     * @param list<AccountId> $accounts
     *
     * @return Closure(int, int): void
     */
    private function httpTransfers(string $run, string $baseUrl, array $accounts): Closure
    {
        $random = null;

        return static function (int $worker, int $i) use ($run, $baseUrl, $accounts, &$random): void {
            $random ??= new Randomizer(new Mt19937(2000 + $worker));
            [$from, $other] = self::pair($random, $accounts);

            $context = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => sprintf("Content-Type: application/json\r\nIdempotency-Key: bench-%s-http-%d-%d\r\nConnection: close", $run, $worker, $i),
                'content' => json_encode(['from' => $from->value, 'to' => $other->value, 'amount' => '0.01'], JSON_THROW_ON_ERROR),
                'ignore_errors' => true,
            ]]);

            $body = file_get_contents($baseUrl . '/transfers', false, $context);
            $status = $http_response_header[0] ?? '';

            if ($body === false || !str_contains($status, ' 201 ')) {
                throw new RuntimeException(sprintf('HTTP transfer failed: %s %s', $status, (string) $body));
            }
        };
    }

    /**
     * Two different wallets, picked at random.
     *
     * @param list<AccountId> $accounts
     *
     * @return array{AccountId, AccountId}
     */
    private static function pair(Randomizer $random, array $accounts): array
    {
        $count = count($accounts);
        $first = $random->getInt(0, $count - 1);
        $second = ($first + $random->getInt(1, $count - 1)) % $count;

        return [
            $accounts[$first] ?? throw new RuntimeException('Not enough wallets.'),
            $accounts[$second] ?? throw new RuntimeException('Not enough wallets.'),
        ];
    }

    /**
     * @return list<AccountId>
     */
    private function fundedWallets(string $run, int $count): array
    {
        $accounts = [];

        for ($i = 0; $i < $count; ++$i) {
            $accounts[] = $this->wallet($run, 'w' . $i, '1000000.00');
        }

        return $accounts;
    }

    private function wallet(string $run, string $name, string $deposit): AccountId
    {
        $id = AccountId::fromString(($this->openAccount)(new OpenAccount(
            IdempotencyKey::fromString(sprintf('bench-%s-open-%s', $run, $name)),
            sprintf('bench-%s-%s', $run, $name),
            'USD',
        ))->account->id);

        if ($deposit !== '0') {
            $this->money->deposit(new Deposit(IdempotencyKey::fromString(sprintf('bench-%s-fund-%s', $run, $name)), $id, $deposit));
        }

        return $id;
    }

    /**
     * @param list<array{string, int, float, float, float, float, float}> $rows
     */
    private function report(array $rows, float $reconcileMs, int $workers): string
    {
        $postings = $this->connection->fetchOne('SELECT count(*) FROM postings');
        $postgres = $this->connection->fetchOne('SHOW server_version');

        $lines = [
            '| Scenario | Operations | Throughput (ops/s) | p50 (ms) | p95 (ms) | p99 (ms) |',
            '| --- | ---: | ---: | ---: | ---: | ---: |',
        ];

        foreach ($rows as [$name, $count, , $throughput, $p50, $p95, $p99]) {
            $lines[] = sprintf('| %s | %s | %s | %.1f | %.1f | %.1f |', $name, number_format($count), number_format($throughput), $p50, $p95, $p99);
        }

        return implode("\n", [
            '# Benchmark',
            '',
            sprintf('`bin/console ledger:benchmark --workers=%d`, %s. PHP %s, PostgreSQL %s, %d CPUs visible to the container.', $workers, date('Y-m-d'), PHP_VERSION, is_scalar($postgres) ? (string) $postgres : '?', self::cpus()),
            '',
            ...$lines,
            '',
            sprintf('`ledger:reconcile` over the resulting %s postings: %.0f ms.', number_format(is_numeric($postings) ? (int) $postings : 0), $reconcileMs),
            '',
        ]);
    }

    private static function cpus(): int
    {
        $cpuinfo = @file_get_contents('/proc/cpuinfo');

        return $cpuinfo === false ? 0 : mb_substr_count($cpuinfo, "\nprocessor") + (str_starts_with($cpuinfo, 'processor') ? 1 : 0);
    }
}
