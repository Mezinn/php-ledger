<?php

declare(strict_types=1);

namespace App\Escrow\Application;

final readonly class HoldResult
{
    public function __construct(
        public HoldView $hold,
        public bool $replayed,
    ) {}
}
