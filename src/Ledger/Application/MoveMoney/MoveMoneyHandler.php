<?php

declare(strict_types=1);

namespace App\Ledger\Application\MoveMoney;

use App\Ledger\Application\PostTransaction\PostedTransaction;
use App\Ledger\Application\PostTransaction\PostTransaction;
use App\Ledger\Application\PostTransaction\PostTransactionHandler;
use App\Ledger\Domain\Account;
use App\Ledger\Domain\AccountRepository;
use App\Ledger\Domain\AccountType;
use App\Ledger\Domain\Entry;
use App\Ledger\Domain\Exception\InvalidTransaction;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Money;

/**
 * Deposits, withdrawals and transfers between wallets, translated into balanced entries.
 */
final readonly class MoveMoneyHandler
{
    public function __construct(
        private AccountRepository $accounts,
        private PostTransactionHandler $post,
    ) {}

    public function deposit(Deposit $command): PostedTransaction
    {
        $wallet = $this->wallet($command->account);
        $amount = $this->positive($command->amount, $wallet);
        $external = $this->accounts->systemAccount(AccountType::External, $wallet->currency);

        return ($this->post)(new PostTransaction($command->idempotencyKey, 'deposit', [
            Entry::from($external, $amount),
            Entry::to($wallet->id, $amount),
        ], $command->reference));
    }

    public function withdraw(Withdraw $command): PostedTransaction
    {
        $wallet = $this->wallet($command->account);
        $amount = $this->positive($command->amount, $wallet);
        $external = $this->accounts->systemAccount(AccountType::External, $wallet->currency);

        return ($this->post)(new PostTransaction($command->idempotencyKey, 'withdrawal', [
            Entry::from($wallet->id, $amount),
            Entry::to($external, $amount),
        ], $command->reference));
    }

    public function transfer(Transfer $command): PostedTransaction
    {
        $from = $this->wallet($command->from);
        $to = $this->wallet($command->to);
        $amount = $this->positive($command->amount, $from);
        $fee = $command->fee === null ? Money::zero($from->currency) : Money::parse($command->fee, $from->currency);

        if ($fee->isNegative()) {
            throw InvalidTransaction::negativeFee();
        }

        $entries = [
            Entry::from($from->id, $amount->plus($fee)),
            Entry::to($to->id, $amount),
        ];

        if ($fee->isPositive()) {
            $entries[] = Entry::to($this->accounts->systemAccount(AccountType::Fees, $from->currency), $fee);
        }

        return ($this->post)(new PostTransaction($command->idempotencyKey, 'transfer', $entries, $command->reference));
    }

    private function wallet(AccountId $id): Account
    {
        $account = $this->accounts->get($id);

        if ($account->type !== AccountType::Wallet) {
            throw InvalidTransaction::notAWallet($id);
        }

        return $account;
    }

    private function positive(string $amount, Account $account): Money
    {
        $money = Money::parse($amount, $account->currency);

        if (!$money->isPositive()) {
            throw InvalidTransaction::notPositive($money);
        }

        return $money;
    }
}
