<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Http;

use App\Ledger\Application\History\GetAccountHistoryHandler;
use App\Ledger\Application\OpenAccount\OpenAccount;
use App\Ledger\Application\OpenAccount\OpenAccountHandler;
use App\Ledger\Application\View\GetAccountHandler;
use App\Ledger\Infrastructure\Http\Request\OpenAccountRequest;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Infrastructure\Http\Json;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final readonly class AccountController
{
    public function __construct(
        private OpenAccountHandler $open,
        private GetAccountHandler $get,
        private GetAccountHistoryHandler $history,
    ) {}

    #[Route('/accounts', methods: ['POST'])]
    public function open(IdempotencyKey $idempotencyKey, #[MapRequestPayload] OpenAccountRequest $request): JsonResponse
    {
        $opened = ($this->open)(new OpenAccount($idempotencyKey, $request->owner, $request->currency));

        return Json::written(LedgerJson::account($opened->account), $opened->replayed);
    }

    #[Route('/accounts/{id}', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        return new JsonResponse(LedgerJson::account(($this->get)(AccountId::fromString($id))));
    }

    #[Route('/accounts/{id}/history', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function history(string $id, #[MapQueryParameter] int $limit = 20, #[MapQueryParameter] ?int $before = null): JsonResponse
    {
        $page = ($this->history)(AccountId::fromString($id), $limit, $before);

        return new JsonResponse([
            'data' => array_map(LedgerJson::historyLine(...), $page->lines),
            'next_before' => $page->nextBefore,
        ]);
    }
}
