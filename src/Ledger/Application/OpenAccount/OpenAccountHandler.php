<?php

declare(strict_types=1);

namespace App\Ledger\Application\OpenAccount;

use App\Ledger\Application\View\AccountView;
use App\Ledger\Domain\Account;
use App\Ledger\Domain\AccountRepository;
use App\Ledger\Domain\AccountType;
use App\Shared\Application\Currencies;
use App\Shared\Application\RetryTransaction;
use App\Shared\Application\TransactionRunner;
use App\Shared\Domain\AccountId;
use App\Shared\Domain\Exception\IdempotencyKeyReused;
use App\Shared\Domain\Exception\InvalidValue;

final readonly class OpenAccountHandler
{
    public function __construct(
        private TransactionRunner $transactions,
        private AccountRepository $accounts,
        private Currencies $currencies,
    ) {}

    public function __invoke(OpenAccount $command): OpenedAccount
    {
        if (preg_match('/^[A-Za-z0-9_.:-]{1,64}$/', $command->owner) !== 1) {
            throw new InvalidValue('An owner is 1 to 64 letters, digits and "_.:-".');
        }

        $currency = $this->currencies->get($command->currency);

        return $this->transactions->run(function () use ($command, $currency): OpenedAccount {
            $existing = $this->accounts->findByIdempotencyKey($command->idempotencyKey);

            if ($existing !== null) {
                if ($existing->owner !== $command->owner || !$existing->currency->equals($currency)) {
                    throw new IdempotencyKeyReused($command->idempotencyKey);
                }

                return new OpenedAccount(AccountView::of($existing), replayed: true);
            }

            $account = Account::open(AccountId::generate(), AccountType::Wallet, $currency, $command->owner);

            if (!$this->accounts->add($account, $command->idempotencyKey)) {
                throw new RetryTransaction('The idempotency key was taken by a concurrent request.');
            }

            return new OpenedAccount(AccountView::of($account), replayed: false);
        });
    }
}
