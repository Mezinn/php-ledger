<?php

declare(strict_types=1);

namespace App\Escrow\Domain;

enum HoldStatus: string
{
    /** The seller's funds are locked; the buyer is paying outside the platform. */
    case Open = 'open';

    /** One side raised a dispute. The funds stay locked until an arbiter resolves it. */
    case Disputed = 'disputed';

    /** The buyer got the funds, minus the fee. Final. */
    case Released = 'released';

    /** The seller got the funds back. Final. */
    case Refunded = 'refunded';

    public function isSettled(): bool
    {
        return $this === self::Released || $this === self::Refunded;
    }
}
