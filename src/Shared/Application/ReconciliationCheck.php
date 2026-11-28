<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * One invariant the stored data must satisfy, checked from scratch.
 */
interface ReconciliationCheck
{
    public function description(): string;

    /**
     * @return list<string> one line per discrepancy; empty when the invariant holds
     */
    public function discrepancies(): array;
}
