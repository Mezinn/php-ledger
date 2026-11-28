<?php

declare(strict_types=1);

namespace App\Rates\Application;

use App\Rates\Domain\CrossRate;
use App\Shared\Domain\Currency;
use Closure;

interface RateCache
{
    /**
     * Returns the cached rate, or computes and caches it.
     *
     * One call, not a get and a put: the cache generation has to be read once and the result
     * stored under that same generation. Otherwise a rate computed from the old quotes could be
     * stored under the generation that a quote change has just started.
     *
     * @param Closure(): CrossRate $compute
     */
    public function remember(Currency $base, Currency $quote, Closure $compute): CrossRate;

    /**
     * Drops every cached rate. Called after a quote changes, once the change is committed.
     */
    public function invalidate(): void;
}
