<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Console;

use App\Shared\Application\Reconciler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Recomputes the books from postings and holds and compares them with the stored balances.
 *
 * It reports and exits non-zero; it never "fixes" anything. A mismatch in a ledger is an incident
 * to investigate, and silently overwriting the stored balance would destroy the evidence.
 */
#[AsCommand(name: 'ledger:reconcile', description: 'Recompute balances from postings and check every invariant of the books')]
final readonly class ReconcileCommand
{
    public function __construct(
        private Reconciler $reconciler,
    ) {}

    public function __invoke(SymfonyStyle $io): int
    {
        $failed = 0;

        foreach ($this->reconciler->run() as $result) {
            if ($result['discrepancies'] === []) {
                $io->writeln(sprintf(' <info>✔</info> %s <comment>(%.0f ms)</comment>', $result['check'], $result['ms']));

                continue;
            }

            ++$failed;
            $io->writeln(sprintf(' <error>✘</error> %s', $result['check']));
            $io->listing($result['discrepancies']);
        }

        if ($failed > 0) {
            $io->error(sprintf('%d check(s) failed.', $failed));

            return Command::FAILURE;
        }

        $io->success('The books reconcile.');

        return Command::SUCCESS;
    }
}
