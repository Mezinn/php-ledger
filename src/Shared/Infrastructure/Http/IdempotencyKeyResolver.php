<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Domain\IdempotencyKey;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Gives a controller argument typed IdempotencyKey the request's Idempotency-Key header.
 * Every action that writes money asks for one, so a write without the header can't happen.
 */
final readonly class IdempotencyKeyResolver implements ValueResolverInterface
{
    public const string HEADER = 'Idempotency-Key';

    /**
     * @return iterable<IdempotencyKey>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if ($argument->getType() !== IdempotencyKey::class) {
            return [];
        }

        $header = $request->headers->get(self::HEADER);

        if ($header === null || $header === '') {
            throw new BadRequestHttpException(sprintf('The %s header is required for this request.', self::HEADER));
        }

        try {
            return [IdempotencyKey::fromString($header)];
        } catch (InvalidValue $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }
    }
}
