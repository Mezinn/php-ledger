<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Domain\Money;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * JSON conventions of the API: amounts are decimal strings with their currency, never numbers,
 * because a JSON number is a double to most clients; times are RFC 3339 in UTC.
 */
final class Json
{
    /**
     * @return array{amount: string, currency: string}
     */
    public static function money(Money $money): array
    {
        return ['amount' => $money->toDecimal(), 'currency' => $money->currency->code];
    }

    /**
     * @return ($money is null ? null : array{amount: string, currency: string})
     */
    public static function nullableMoney(?Money $money): ?array
    {
        return $money === null ? null : self::money($money);
    }

    public static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::RFC3339_EXTENDED);
    }

    /**
     * The answer to a write: 201 the first time, the same body with 200 and Idempotent-Replayed
     * when the idempotency key had been used before and nothing new happened.
     *
     * @param array<string, mixed> $body
     */
    public static function written(array $body, bool $replayed): JsonResponse
    {
        $response = new JsonResponse($body, $replayed ? Response::HTTP_OK : Response::HTTP_CREATED);

        if ($replayed) {
            $response->headers->set('Idempotent-Replayed', 'true');
        }

        return $response;
    }
}
