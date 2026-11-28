<?php

declare(strict_types=1);

namespace App\Ledger\Application\History;

use App\Ledger\Domain\AccountRepository;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Exception\InvalidValue;

final readonly class GetAccountHistoryHandler
{
    public const int MAX_LIMIT = 100;

    public function __construct(
        private AccountRepository $accounts,
        private AccountHistory $history,
    ) {}

    public function __invoke(AccountId $account, int $limit = 20, ?int $before = null): HistoryPage
    {
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new InvalidValue(sprintf('The limit must be between 1 and %d.', self::MAX_LIMIT));
        }

        return $this->history->page($this->accounts->get($account), $limit, $before);
    }
}
