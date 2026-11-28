<?php

declare(strict_types=1);

namespace App\Ledger\Application\History;

use App\Ledger\Domain\Account;

/**
 * Read side: an account's postings, newest first, paged by posting sequence rather than by offset
 * so that a page stays cheap however deep it is and doesn't shift while new postings arrive.
 */
interface AccountHistory
{
    public function page(Account $account, int $limit, ?int $before): HistoryPage;
}
