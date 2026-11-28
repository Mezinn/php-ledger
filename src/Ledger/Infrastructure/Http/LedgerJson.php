<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Http;

use App\Ledger\Application\History\HistoryLine;
use App\Ledger\Application\View\AccountView;
use App\Ledger\Application\View\PostingView;
use App\Ledger\Application\View\TransactionView;
use App\Shared\Infrastructure\Http\Json;

final class LedgerJson
{
    /**
     * @return array<string, mixed>
     */
    public static function account(AccountView $account): array
    {
        return [
            'id' => $account->id,
            'type' => $account->type,
            'owner' => $account->owner,
            'balance' => Json::money($account->balance),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function transaction(TransactionView $transaction): array
    {
        return [
            'id' => $transaction->id,
            'kind' => $transaction->kind,
            'reference' => $transaction->reference,
            'posted_at' => Json::time($transaction->postedAt),
            'postings' => array_map(static fn(PostingView $posting): array => [
                'account' => $posting->account,
                'amount' => Json::money($posting->amount),
                'balance_after' => Json::money($posting->balanceAfter),
            ], $transaction->postings),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function historyLine(HistoryLine $line): array
    {
        return [
            'sequence' => $line->sequence,
            'transaction' => $line->transactionId,
            'kind' => $line->kind,
            'reference' => $line->reference,
            'amount' => Json::money($line->amount),
            'balance_after' => Json::money($line->balanceAfter),
            'posted_at' => Json::time($line->postedAt),
        ];
    }
}
