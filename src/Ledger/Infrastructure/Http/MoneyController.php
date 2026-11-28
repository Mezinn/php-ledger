<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Http;

use App\Ledger\Application\MoveMoney\Deposit;
use App\Ledger\Application\MoveMoney\MoveMoneyHandler;
use App\Ledger\Application\MoveMoney\Transfer;
use App\Ledger\Application\MoveMoney\Withdraw;
use App\Ledger\Infrastructure\Http\Request\AmountRequest;
use App\Ledger\Infrastructure\Http\Request\TransferRequest;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\IdempotencyKey;
use App\Shared\Infrastructure\Http\Json;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class MoneyController
{
    public function __construct(
        private MoveMoneyHandler $money,
    ) {}

    #[Route('/deposits', methods: ['POST'])]
    public function deposit(IdempotencyKey $idempotencyKey, #[MapRequestPayload] AmountRequest $request): JsonResponse
    {
        $posted = $this->money->deposit(new Deposit($idempotencyKey, AccountId::fromString($request->account), $request->amount, $request->reference));

        return Json::written(LedgerJson::transaction($posted->transaction), $posted->replayed);
    }

    #[Route('/withdrawals', methods: ['POST'])]
    public function withdraw(IdempotencyKey $idempotencyKey, #[MapRequestPayload] AmountRequest $request): JsonResponse
    {
        $posted = $this->money->withdraw(new Withdraw($idempotencyKey, AccountId::fromString($request->account), $request->amount, $request->reference));

        return Json::written(LedgerJson::transaction($posted->transaction), $posted->replayed);
    }

    #[Route('/transfers', methods: ['POST'])]
    public function transfer(IdempotencyKey $idempotencyKey, #[MapRequestPayload] TransferRequest $request): JsonResponse
    {
        $posted = $this->money->transfer(new Transfer(
            $idempotencyKey,
            AccountId::fromString($request->from),
            AccountId::fromString($request->to),
            $request->amount,
            $request->fee,
            $request->reference,
        ));

        return Json::written(LedgerJson::transaction($posted->transaction), $posted->replayed);
    }
}
