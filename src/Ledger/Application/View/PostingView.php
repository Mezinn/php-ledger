<?php

declare(strict_types=1);

namespace App\Ledger\Application\View;

use App\Shared\Domain\Money;

final readonly class PostingView
{
    public function __construct(
        public string $account,
        public Money $amount,
        public Money $balanceAfter,
    ) {}
}
