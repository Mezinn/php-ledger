<?php

declare(strict_types=1);

namespace App\Escrow\Application;

use App\Escrow\Domain\Hold;
use App\Escrow\Domain\HoldAction;
use App\Shared\Domain\Money;
use DateTimeImmutable;

final readonly class HoldView
{
    /**
     * @param list<array{HoldAction, DateTimeImmutable}> $history
     */
    public function __construct(
        public string $id,
        public string $deal,
        public string $seller,
        public string $buyer,
        public Money $amount,
        public Money $fee,
        public string $status,
        public DateTimeImmutable $openedAt,
        public ?DateTimeImmutable $settledAt,
        public array $history,
    ) {}

    /**
     * @param list<array{HoldAction, DateTimeImmutable}> $history
     */
    public static function of(Hold $hold, array $history): self
    {
        return new self(
            $hold->id->value,
            $hold->deal,
            $hold->seller->value,
            $hold->buyer->value,
            $hold->amount,
            $hold->fee,
            $hold->status()->value,
            $hold->openedAt,
            $hold->settledAt(),
            $history,
        );
    }
}
