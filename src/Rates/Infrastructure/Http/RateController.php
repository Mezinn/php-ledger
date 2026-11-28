<?php

declare(strict_types=1);

namespace App\Rates\Infrastructure\Http;

use App\Rates\Application\GetRateHandler;
use App\Rates\Application\SetRate;
use App\Rates\Application\SetRateHandler;
use App\Shared\Infrastructure\Http\Json;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class RateController
{
    private const string CODE = '[A-Z][A-Z0-9]{1,9}';

    public function __construct(
        private SetRateHandler $set,
        private GetRateHandler $get,
    ) {}

    #[Route('/rates/{base}/{quote}', requirements: ['base' => self::CODE, 'quote' => self::CODE], methods: ['PUT'])]
    public function set(string $base, string $quote, #[MapRequestPayload] SetRateRequest $request): JsonResponse
    {
        $rate = ($this->set)(new SetRate($base, $quote, $request->rate));

        return new JsonResponse([
            'base' => $rate->base->code,
            'quote' => $rate->quote->code,
            'rate' => $rate->rate->toString(),
            'as_of' => Json::time($rate->asOf),
        ]);
    }

    #[Route('/rates/{base}/{quote}', requirements: ['base' => self::CODE, 'quote' => self::CODE], methods: ['GET'])]
    public function get(string $base, string $quote): JsonResponse
    {
        $cross = ($this->get)($base, $quote);

        return new JsonResponse([
            'base' => $cross->rate->base->code,
            'quote' => $cross->rate->quote->code,
            'rate' => $cross->rate->rate->toString(),
            'as_of' => Json::time($cross->rate->asOf),
            'path' => $cross->path,
        ]);
    }
}
