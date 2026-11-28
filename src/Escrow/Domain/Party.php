<?php

declare(strict_types=1);

namespace App\Escrow\Domain;

enum Party: string
{
    case Buyer = 'buyer';
    case Seller = 'seller';
}
