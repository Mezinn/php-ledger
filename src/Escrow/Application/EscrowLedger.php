<?php

declare(strict_types=1);

namespace App\Escrow\Application;

use App\Escrow\Domain\EscrowAccounts;
use App\Escrow\Domain\Leg;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Exception\RuleViolation;
use App\Shared\Domain\IdempotencyKey;

/**
 * What escrow needs from the ledger. Escrow never writes balances; it asks the ledger to book legs.
 */
interface EscrowLedger
{
    /**
     * @throws NotFound when there's no such account
     * @throws RuleViolation when the account isn't a customer wallet
     */
    public function walletCurrency(AccountId $account): Currency;

    public function accountsFor(Currency $currency): EscrowAccounts;

    /**
     * Books the legs as one balanced ledger transaction, once per key.
     *
     * @param list<Leg> $legs
     */
    public function book(IdempotencyKey $idempotencyKey, string $kind, array $legs, string $reference): void;
}
