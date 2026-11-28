<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Accounts belong to the ledger, but escrow and reports refer to them, so the id is shared.
 */
final readonly class AccountId
{
    use Uuid;
}
