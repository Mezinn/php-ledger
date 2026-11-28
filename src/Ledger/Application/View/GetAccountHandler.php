<?php

declare(strict_types=1);

namespace App\Ledger\Application\View;

use App\Ledger\Domain\AccountRepository;
use App\Shared\Domain\AccountId;

final readonly class GetAccountHandler
{
    public function __construct(
        private AccountRepository $accounts,
    ) {}

    public function __invoke(AccountId $id): AccountView
    {
        return AccountView::of($this->accounts->get($id));
    }
}
