<?php

declare(strict_types=1);

namespace App\Ledger\Application\PostTransaction;

use App\Ledger\Application\View\TransactionView;

final readonly class PostedTransaction
{
    /**
     * @param bool $replayed true when the key had been used before and nothing new was booked
     */
    public function __construct(
        public TransactionView $transaction,
        public bool $replayed,
    ) {}
}
