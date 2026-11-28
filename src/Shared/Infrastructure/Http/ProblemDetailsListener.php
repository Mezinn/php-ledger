<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Domain\Exception\Conflict;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Exception\RuleViolation;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Throwable;

/**
 * Turns every error into an RFC 9457 problem document. Domain exceptions say what kind of
 * problem they are through a marker interface, so no exception class is listed here.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION)]
final readonly class ProblemDetailsListener
{
    public function __construct(
        private LoggerInterface $logger,
    ) {}

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        [$status, $detail] = $this->classify($exception);

        $problem = [
            'type' => 'about:blank',
            'title' => Response::$statusTexts[$status] ?? 'Error',
            'status' => $status,
            'detail' => $detail,
        ];

        $violations = self::violations($exception);

        if ($violations !== []) {
            $problem['violations'] = $violations;
        }

        $response = new JsonResponse($problem, $status, ['Content-Type' => 'application/problem+json']);

        if ($exception instanceof HttpExceptionInterface) {
            $response->headers->add($exception->getHeaders());
        }

        $event->setResponse($response);
    }

    /**
     * @return array{int, string}
     */
    private function classify(Throwable $exception): array
    {
        return match (true) {
            $exception instanceof NotFound => [Response::HTTP_NOT_FOUND, $exception->getMessage()],
            $exception instanceof Conflict => [Response::HTTP_CONFLICT, $exception->getMessage()],
            $exception instanceof RuleViolation => [Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage()],
            $exception instanceof HttpExceptionInterface => [$exception->getStatusCode(), $exception->getMessage()],
            default => $this->unexpected($exception),
        };
    }

    /**
     * @return array{int, string}
     */
    private function unexpected(Throwable $exception): array
    {
        $this->logger->error('Unhandled exception: {message}', ['message' => $exception->getMessage(), 'exception' => $exception]);

        return [Response::HTTP_INTERNAL_SERVER_ERROR, 'Something went wrong on our side. Nothing was written.'];
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    private static function violations(Throwable $exception): array
    {
        $previous = $exception->getPrevious();

        if (!$previous instanceof ValidationFailedException) {
            return [];
        }

        $violations = [];

        /** @var ConstraintViolationInterface $violation */
        foreach ($previous->getViolations() as $violation) {
            $violations[] = ['field' => $violation->getPropertyPath(), 'message' => (string) $violation->getMessage()];
        }

        return $violations;
    }
}
