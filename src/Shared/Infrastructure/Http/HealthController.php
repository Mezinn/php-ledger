<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Doctrine\DBAL\Connection;
use Predis\ClientInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class HealthController
{
    public function __construct(
        private Connection $connection,
        private ClientInterface $redis,
    ) {}

    #[Route('/health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $this->connection->fetchOne('SELECT 1');
        $this->redis->ping();

        return new JsonResponse(['status' => 'ok']);
    }
}
