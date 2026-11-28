<?php

declare(strict_types=1);

namespace App\Rates\Application;

final readonly class SetRate
{
    public function __construct(
        public string $base,
        public string $quote,
        public string $rate,
    ) {}
}
