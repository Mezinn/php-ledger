<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http;

use App\Portfolio\Application\GetProfitAndLossHandler;
use App\Portfolio\Application\PositionView;
use App\Portfolio\Application\RecordTrade;
use App\Portfolio\Application\RecordTradeHandler;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Infrastructure\Http\Json;
use DateTimeImmutable;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class PortfolioController
{
    private const string ID = '[A-Za-z0-9_.:-]{1,64}';

    public function __construct(
        private RecordTradeHandler $record,
        private GetProfitAndLossHandler $pnl,
    ) {}

    #[Route('/portfolios/{portfolio}/trades', requirements: ['portfolio' => self::ID], methods: ['POST'])]
    public function record(IdempotencyKey $idempotencyKey, string $portfolio, #[MapRequestPayload] RecordTradeRequest $request): JsonResponse
    {
        $recorded = ($this->record)(new RecordTrade(
            $idempotencyKey,
            $portfolio,
            $request->side,
            $request->asset,
            $request->quote,
            $request->quantity,
            $request->total,
            $request->fee,
            $request->fee_currency,
            $request->executed_at === null ? null : new DateTimeImmutable($request->executed_at),
        ));

        $trade = $recorded->trade;

        return Json::written([
            'id' => $trade->id,
            'portfolio' => $trade->portfolio,
            'side' => $trade->side,
            'quantity' => Json::money($trade->quantity),
            'total' => Json::money($trade->total),
            'fee' => Json::money($trade->fee),
            'executed_at' => Json::time($trade->executedAt),
        ], $recorded->replayed);
    }

    #[Route('/portfolios/{portfolio}/pnl', requirements: ['portfolio' => self::ID], methods: ['GET'])]
    public function pnl(string $portfolio, #[MapQueryParameter] ?string $currency = null): JsonResponse
    {
        $report = ($this->pnl)($portfolio, $currency);

        return new JsonResponse([
            'portfolio' => $report->portfolio,
            'positions' => array_map(static fn(PositionView $position): array => [
                'pair' => $position->pair,
                'quantity' => Json::money($position->quantity),
                'cost_basis' => Json::money($position->costBasis),
                'price' => $position->price?->toString(),
                'market_value' => Json::nullableMoney($position->marketValue),
                'realised' => Json::money($position->realised),
                'unrealised' => Json::nullableMoney($position->unrealised),
                'fees' => Json::money($position->fees),
            ], $report->positions),
            'total' => $currency === null ? null : [
                'realised' => Json::nullableMoney($report->realised),
                'unrealised' => Json::nullableMoney($report->unrealised),
                'fees' => Json::nullableMoney($report->fees),
            ],
            'missing_rates' => $report->missingRates,
        ]);
    }
}
