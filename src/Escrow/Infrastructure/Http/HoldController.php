<?php

declare(strict_types=1);

namespace App\Escrow\Infrastructure\Http;

use App\Escrow\Application\GetHoldHandler;
use App\Escrow\Application\HoldResult;
use App\Escrow\Application\HoldView;
use App\Escrow\Application\OpenHold;
use App\Escrow\Application\OpenHoldHandler;
use App\Escrow\Application\SettleHold;
use App\Escrow\Application\SettleHoldHandler;
use App\Escrow\Domain\HoldId;
use App\Escrow\Domain\Party;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Infrastructure\Http\Json;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * There's no authentication in this demo, so nothing checks that the seller is the one releasing
 * or that an arbiter is the one resolving. In a real deployment each action sits behind its role.
 */
final readonly class HoldController
{
    public function __construct(
        private OpenHoldHandler $open,
        private SettleHoldHandler $settle,
        private GetHoldHandler $get,
    ) {}

    #[Route('/holds', methods: ['POST'])]
    public function open(IdempotencyKey $idempotencyKey, #[MapRequestPayload] OpenHoldRequest $request): JsonResponse
    {
        return self::written(($this->open)(new OpenHold(
            $idempotencyKey,
            $request->deal,
            AccountId::fromString($request->seller),
            AccountId::fromString($request->buyer),
            $request->amount,
            $request->fee,
        )));
    }

    #[Route('/holds/{id}', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        return new JsonResponse(self::hold(($this->get)(HoldId::fromString($id))));
    }

    #[Route('/holds/{id}/release', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function release(IdempotencyKey $idempotencyKey, string $id): JsonResponse
    {
        return self::written(($this->settle)(SettleHold::release($idempotencyKey, HoldId::fromString($id))));
    }

    #[Route('/holds/{id}/refund', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function refund(IdempotencyKey $idempotencyKey, string $id): JsonResponse
    {
        return self::written(($this->settle)(SettleHold::refund($idempotencyKey, HoldId::fromString($id))));
    }

    #[Route('/holds/{id}/dispute', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function dispute(IdempotencyKey $idempotencyKey, string $id): JsonResponse
    {
        return self::written(($this->settle)(SettleHold::dispute($idempotencyKey, HoldId::fromString($id))));
    }

    #[Route('/holds/{id}/resolve', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function resolve(IdempotencyKey $idempotencyKey, string $id, #[MapRequestPayload] ResolveRequest $request): JsonResponse
    {
        return self::written(($this->settle)(SettleHold::resolve($idempotencyKey, HoldId::fromString($id), Party::from($request->winner))));
    }

    private static function written(HoldResult $result): JsonResponse
    {
        return Json::written(self::hold($result->hold), $result->replayed);
    }

    /**
     * @return array<string, mixed>
     */
    private static function hold(HoldView $hold): array
    {
        return [
            'id' => $hold->id,
            'deal' => $hold->deal,
            'seller' => $hold->seller,
            'buyer' => $hold->buyer,
            'amount' => Json::money($hold->amount),
            'fee' => Json::money($hold->fee),
            'status' => $hold->status,
            'opened_at' => Json::time($hold->openedAt),
            'settled_at' => $hold->settledAt === null ? null : Json::time($hold->settledAt),
            'history' => array_map(
                static fn(array $event): array => ['action' => $event[0]->value, 'at' => Json::time($event[1])],
                $hold->history,
            ),
        ];
    }
}
