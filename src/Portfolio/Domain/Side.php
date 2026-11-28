<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

enum Side: string
{
    case Buy = 'buy';
    case Sell = 'sell';
}
