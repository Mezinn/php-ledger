<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * Runs every reconciliation check the contexts register.
 */
final readonly class Reconciler
{
    /**
     * @param iterable<ReconciliationCheck> $checks
     */
    public function __construct(
        private iterable $checks,
    ) {}

    /**
     * @return list<array{check: string, discrepancies: list<string>, ms: float}>
     */
    public function run(): array
    {
        $results = [];

        foreach ($this->checks as $check) {
            $started = hrtime(true);
            $discrepancies = $check->discrepancies();
            $results[] = ['check' => $check->description(), 'discrepancies' => $discrepancies, 'ms' => (hrtime(true) - $started) / 1e6];
        }

        return $results;
    }

    /**
     * @return list<string> every discrepancy, prefixed with its check
     */
    public function discrepancies(): array
    {
        $all = [];

        foreach ($this->run() as $result) {
            foreach ($result['discrepancies'] as $discrepancy) {
                $all[] = $result['check'] . ': ' . $discrepancy;
            }
        }

        return $all;
    }
}
