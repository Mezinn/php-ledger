<?php

declare(strict_types=1);

namespace App\Ledger\Domain;

use App\Shared\Domain\Uuid;

final readonly class TransactionId
{
    use Uuid;
}
