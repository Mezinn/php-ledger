<?php

declare(strict_types=1);

use App\Ledger\Application\MoveMoney\MoveMoneyHandler;
use App\Ledger\Application\MoveMoney\Transfer;
use App\Shared\Application\Reconciler;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

beforeEach(function (): void {
    $this->alice = $this->wallet('USD', '100.00');
    $this->bob = $this->wallet('USD', '20.00', 'bob');
    $this->service(MoveMoneyHandler::class)->transfer(new Transfer(self::key(), $this->alice, $this->bob, '12.34', fee: '0.10'));
    $this->reconcile = function (): CommandTester {
        $tester = new CommandTester((new Application(self::$kernel))->find('ledger:reconcile'));
        $tester->execute([]);

        return $tester;
    };
});

it('finds nothing wrong with books written through the application', function (): void {
    $tester = ($this->reconcile)();

    expect($tester->getStatusCode())->toBe(0)
        ->and($tester->getDisplay())->toContain('The books reconcile.');
});

it('catches a balance changed behind the ledger\'s back', function (): void {
    $this->connection()->executeStatement('UPDATE accounts SET balance = balance + 1 WHERE id = ?', [$this->bob->value]);

    $discrepancies = $this->service(Reconciler::class)->discrepancies();

    expect($discrepancies)->toHaveCount(2)
        ->and($discrepancies[0])->toContain('Every account balance equals the sum of its postings: account ' . $this->bob->value)
        ->and($discrepancies[1])->toContain('USD balances sum to 1 minor units')
        ->and(($this->reconcile)()->getStatusCode())->toBe(1);
});

it('catches a posting booked against a stale balance', function (): void {
    // What a lost update leaves behind: two postings computed from the same starting balance.
    $connection = $this->connection();
    $connection->executeStatement('ALTER TABLE postings DISABLE TRIGGER postings_append_only');
    $connection->executeStatement('UPDATE postings SET balance_after = balance_after + 5 WHERE id = (SELECT max(id) FROM postings WHERE account_id = ?)', [$this->bob->value]);
    $connection->executeStatement('ALTER TABLE postings ENABLE TRIGGER postings_append_only');

    expect($this->service(Reconciler::class)->discrepancies())->toHaveCount(1)
        ->and($this->service(Reconciler::class)->discrepancies()[0])->toContain('balance_after');
});
