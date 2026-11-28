<?php

declare(strict_types=1);

namespace App\Escrow\Domain;

use App\Shared\Domain\AccountId;

/**
 * The ledger accounts a hold moves money through, for the hold's currency.
 */
final readonly class EscrowAccounts
{
    public function __construct(
        public AccountId $escrow,
        public AccountId $fees,
    ) {}
}
