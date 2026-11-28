<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Process;

use Closure;
use Doctrine\DBAL\Connection;
use JsonException;
use Predis\ClientInterface;
use RuntimeException;
use Throwable;

/**
 * Runs a closure in several forked processes at once, each with its own database connection,
 * and collects what each returned. Used by the concurrency tests and the benchmark: real
 * parallel writers against one Postgres, not interleaved calls in one process.
 */
final readonly class Parallel
{
    public function __construct(
        private Connection $connection,
        private ClientInterface $redis,
    ) {}

    /**
     * @param Closure(int $worker): array<array-key, mixed> $work must return something JSON can carry
     *
     * @return list<array<array-key, mixed>> one result per worker, in worker order
     */
    public function run(int $workers, Closure $work): array
    {
        // A forked child must not share the parent's sockets. Both clients reconnect lazily,
        // so after this every process opens its own connections.
        $this->connection->close();
        $this->redis->disconnect();

        $children = [];

        for ($worker = 0; $worker < $workers; ++$worker) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            $parentEnd = $pair[0] ?? throw new RuntimeException('Could not create a socket pair.');
            $childEnd = $pair[1] ?? throw new RuntimeException('Could not create a socket pair.');

            $pid = pcntl_fork();

            if ($pid === -1) {
                throw new RuntimeException('Could not fork.');
            }

            if ($pid === 0) {
                fclose($parentEnd);
                fwrite($childEnd, self::encode($work, $worker));
                fclose($childEnd);

                // Skip the parent's shutdown handlers and destructors: they belong to the parent.
                posix_kill(posix_getpid(), SIGKILL);
            }

            fclose($childEnd);
            $children[$pid] = $parentEnd;
        }

        $results = [];

        foreach ($children as $pid => $socket) {
            $payload = stream_get_contents($socket);
            fclose($socket);
            pcntl_waitpid($pid, $status);
            $results[] = self::decode($payload === false ? '' : $payload);
        }

        return $results;
    }

    /**
     * @param Closure(int): array<array-key, mixed> $work
     */
    private static function encode(Closure $work, int $worker): string
    {
        try {
            return json_encode(['result' => $work($worker)], JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            return json_encode(['error' => $exception::class . ': ' . $exception->getMessage()], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function decode(string $payload): array
    {
        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('A worker died without reporting a result.');
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('A worker reported something that is not a result.');
        }

        if (is_string($decoded['error'] ?? null)) {
            throw new RuntimeException('A worker failed: ' . $decoded['error']);
        }

        $result = $decoded['result'] ?? null;

        if (!is_array($result)) {
            throw new RuntimeException('A worker reported something that is not a result.');
        }

        return $result;
    }
}
