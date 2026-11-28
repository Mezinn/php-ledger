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
 * Only reports, exits non-zero on a mismatch. It doesn't modify data: a mismatch has to be
 * investigated, and overwriting the stored balance would hide it.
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
