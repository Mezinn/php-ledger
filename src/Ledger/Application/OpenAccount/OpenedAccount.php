<?php

declare(strict_types=1);

namespace App\Ledger\Application\OpenAccount;

use App\Ledger\Application\View\AccountView;

final readonly class OpenedAccount
{
    public function __construct(
        public AccountView $account,
        public bool $replayed,
    ) {}
}
