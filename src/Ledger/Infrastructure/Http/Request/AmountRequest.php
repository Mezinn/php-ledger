<?php

declare(strict_types=1);

namespace App\Ledger\Infrastructure\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * A deposit or a withdrawal. The amount is a decimal string in the account's currency.
 */
final readonly class AmountRequest
{
    public function __construct(
        #[Assert\NotBlank, Assert\Uuid]
        public string $account,
        #[Assert\NotBlank]
        public string $amount,
        public ?string $reference = null,
    ) {}
}
