<?php

declare(strict_types=1);

namespace App\Escrow\Infrastructure;

use App\Escrow\Application\EscrowLedger;
use App\Escrow\Domain\EscrowAccounts;
use App\Escrow\Domain\Exception\InvalidHold;
use App\Escrow\Domain\Leg;
use App\Ledger\Application\PostTransaction\PostTransaction;
use App\Ledger\Application\PostTransaction\PostTransactionHandler;
use App\Ledger\Application\View\GetAccountHandler;
use App\Ledger\Application\View\SystemAccounts;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Currency;
use App\Shared\Domain\IdempotencyKey;

/**
 * Escrow's way into the ledger: only through the ledger's application layer, never its tables.
 */
final readonly class LedgerEscrowAdapter implements EscrowLedger
{
    public function __construct(
        private GetAccountHandler $accounts,
        private SystemAccounts $systemAccounts,
        private PostTransactionHandler $post,
    ) {}

    public function walletCurrency(AccountId $account): Currency
    {
        $view = ($this->accounts)($account);

        if ($view->type !== 'wallet') {
            throw InvalidHold::notAWallet($account);
        }

        return $view->balance->currency;
    }

    public function accountsFor(Currency $currency): EscrowAccounts
    {
        return new EscrowAccounts($this->systemAccounts->escrow($currency), $this->systemAccounts->fees($currency));
    }

    public function book(IdempotencyKey $idempotencyKey, string $kind, array $legs, string $reference): void
    {
        ($this->post)(PostTransaction::fromLegs(
            $idempotencyKey,
            $kind,
            array_map(static fn(Leg $leg): array => [$leg->account, $leg->amount], $legs),
            $reference,
        ));
    }
}
