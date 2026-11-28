<?php

declare(strict_types=1);

namespace App\Rates\Domain;

/**
 * The direct quotes the platform knows, e.g. from an exchange feed.
 */
interface QuoteBook
{
    /**
     * Stores the quote, replacing an earlier quote for the same pair in either direction.
     */
    public function save(ExchangeRate $quote): void;

    /**
     * @return list<ExchangeRate>
     */
    public function all(): array;
}
