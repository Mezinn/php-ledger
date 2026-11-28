<?php

declare(strict_types=1);

namespace App\Rates\Infrastructure\Cache;

use App\Rates\Application\RateCache;
use App\Rates\Domain\CrossRate;
use App\Rates\Domain\ExchangeRate;
use App\Shared\Domain\Currency;
use Brick\Math\BigDecimal;
use Closure;
use DateTimeImmutable;
use JsonException;
use Predis\ClientInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Cross rates in Redis, under a generation number.
 *
 * Invalidation is one INCR of the generation. Keys of the old generation are no longer read and
 * expire by their TTL, so there is no SCAN and DEL. The TTL also limits how long a rate is served
 * if an invalidation is lost.
 */
final readonly class RedisRateCache implements RateCache
{
    private const string GENERATION = 'rates:generation';

    public function __construct(
        private ClientInterface $redis,
        #[Autowire('%env(int:RATE_CACHE_TTL)%')]
        private int $ttlSeconds,
    ) {}

    public function remember(Currency $base, Currency $quote, Closure $compute): CrossRate
    {
        $key = sprintf('rates:%d:%s:%s', $this->generation(), $base->code, $quote->code);
        $cached = $this->redis->get($key);

        if (is_string($cached)) {
            $rate = self::decode($cached, $base, $quote);

            if ($rate !== null) {
                return $rate;
            }
        }

        $rate = $compute();
        $this->redis->setex($key, $this->ttlSeconds, self::encode($rate));

        return $rate;
    }

    public function invalidate(): void
    {
        $this->redis->incr(self::GENERATION);
    }

    private function generation(): int
    {
        $generation = $this->redis->get(self::GENERATION);

        return is_string($generation) && ctype_digit($generation) ? (int) $generation : 0;
    }

    private static function encode(CrossRate $rate): string
    {
        return json_encode([
            'rate' => $rate->rate->rate->toString(),
            'as_of' => $rate->rate->asOf->format(DATE_RFC3339_EXTENDED),
            'path' => $rate->path,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * A value that doesn't decode is treated as a miss.
     */
    private static function decode(string $value, Currency $base, Currency $quote): ?CrossRate
    {
        try {
            $data = json_decode($value, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($data) || !is_string($data['rate'] ?? null) || !is_string($data['as_of'] ?? null) || !is_array($data['path'] ?? null)) {
            return null;
        }

        $asOf = DateTimeImmutable::createFromFormat(DATE_RFC3339_EXTENDED, $data['as_of']);

        if ($asOf === false) {
            return null;
        }

        return new CrossRate(
            ExchangeRate::derived($base, $quote, BigDecimal::of($data['rate']), $asOf),
            array_values(array_map(static fn(mixed $code): string => is_string($code) ? $code : '', $data['path'])),
        );
    }
}
