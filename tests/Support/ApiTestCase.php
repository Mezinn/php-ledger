<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Rates\Application\RateCache;
use Doctrine\DBAL\Connection;
use JsonException;
use LogicException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

abstract class ApiTestCase extends WebTestCase
{
    private KernelBrowser $client;

    /**
     * @return array<string, mixed>
     */
    public static function json(Response $response): array
    {
        try {
            $decoded = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new LogicException('The response is not JSON: ' . $response->getContent());
        }

        if (!is_array($decoded)) {
            throw new LogicException('The response is not a JSON object.');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    public static function key(): string
    {
        return 'api-' . Uuid::v4()->toRfc4122();
    }

    /**
     * @param array<string, mixed>|null $body
     */
    public function request(string $method, string $uri, ?array $body = null, ?string $idempotencyKey = null): Response
    {
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

        if ($idempotencyKey !== null) {
            $headers['HTTP_IDEMPOTENCY_KEY'] = $idempotencyKey;
        }

        $this->client->request($method, $uri, server: $headers, content: $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR));

        return $this->client->getResponse();
    }

    /**
     * A write with a fresh idempotency key.
     *
     * @param array<string, mixed>|null $body
     */
    public function write(string $method, string $uri, ?array $body = null): Response
    {
        return $this->request($method, $uri, $body, self::key());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = self::createClient();
        $connection = self::getContainer()->get(Connection::class);
        $cache = self::getContainer()->get(RateCache::class);

        if (!$connection instanceof Connection || !$cache instanceof RateCache) {
            throw new LogicException('The container is not wired as expected.');
        }

        Database::reset($connection);
        $cache->invalidate();
    }
}
