<?php

declare(strict_types=1);

namespace App\Ledger\Application\View;

use App\Ledger\Domain\AccountRepository;
use App\Ledger\Domain\AccountType;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Currency;

/**
 * The platform's own accounts, one of each kind per currency, for contexts that move money through them.
 */
final readonly class SystemAccounts
{
    public function __construct(
        private AccountRepository $accounts,
    ) {}

    public function escrow(Currency $currency): AccountId
    {
        return $this->accounts->systemAccount(AccountType::Escrow, $currency);
    }

    public function fees(Currency $currency): AccountId
    {
        return $this->accounts->systemAccount(AccountType::Fees, $currency);
    }
}
