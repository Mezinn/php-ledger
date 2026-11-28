<?php

declare(strict_types=1);

namespace App\Ledger\Application\View;

use App\Ledger\Domain\Account;
use App\Shared\Domain\Money;

final readonly class AccountView
{
    public function __construct(
        public string $id,
        public string $type,
        public ?string $owner,
        public Money $balance,
    ) {}

    public static function of(Account $account): self
    {
        return new self($account->id->value, $account->type->value, $account->owner, $account->balance());
    }
}
