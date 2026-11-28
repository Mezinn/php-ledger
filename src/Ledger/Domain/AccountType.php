<?php

declare(strict_types=1);

namespace App\Ledger\Domain;

enum AccountType: string
{
    /** A customer's own funds. */
    case Wallet = 'wallet';

    /** Funds locked for open deals, owed to one of the two parties. One per currency. */
    case Escrow = 'escrow';

    /** Fees the platform has earned. One per currency. */
    case Fees = 'fees';

    /**
     * Money outside the ledger: the other side of every deposit and withdrawal. One per currency.
     * Its balance is negative by the amount customers hold, which is what makes the books sum to zero.
     */
    case External = 'external';

    public function allowsNegativeBalance(): bool
    {
        return $this === self::External;
    }

    public function isSystem(): bool
    {
        return $this !== self::Wallet;
    }
}
