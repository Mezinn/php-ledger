<?php

declare(strict_types=1);

namespace App\Escrow\Domain;

enum HoldAction: string
{
    case Opened = 'opened';
    case Released = 'released';
    case Refunded = 'refunded';
    case Disputed = 'disputed';
    case ResolvedForBuyer = 'resolved_for_buyer';
    case ResolvedForSeller = 'resolved_for_seller';
}
