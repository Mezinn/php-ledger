<?php

declare(strict_types=1);

namespace App\Escrow\Application;

use App\Escrow\Domain\HoldId;
use App\Escrow\Domain\HoldRepository;

final readonly class GetHoldHandler
{
    public function __construct(
        private HoldRepository $holds,
    ) {}

    public function __invoke(HoldId $id): HoldView
    {
        return HoldView::of($this->holds->get($id), $this->holds->history($id));
    }
}
