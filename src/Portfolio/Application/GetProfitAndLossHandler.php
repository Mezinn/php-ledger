<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\Portfolio;
use App\Portfolio\Domain\Position;
use App\Portfolio\Domain\TradeRepository;
use App\Shared\Application\Currencies;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Money;
use Brick\Math\BigDecimal;

/**
 * Positions, realised and unrealised result and fees per pair, and optionally all of it summed
 * in one reporting currency, converted at the current cross rates.
 */
final readonly class GetProfitAndLossHandler
{
    public function __construct(
        private TradeRepository $trades,
        private Prices $prices,
        private Currencies $currencies,
    ) {}

    public function __invoke(string $portfolio, ?string $reportIn = null): ProfitAndLoss
    {
        $currency = $reportIn === null ? null : $this->currencies->get($reportIn);
        $missing = [];
        $views = [];
        $totals = $currency === null ? null : [Money::zero($currency), Money::zero($currency), Money::zero($currency)];

        foreach (Portfolio::replay($this->trades->forPortfolio($portfolio))->positions() as $pair => $position) {
            $price = $this->prices->price($position->asset, $position->quote);

            if ($price === null) {
                $missing[] = $pair;
            }

            $view = new PositionView(
                $pair,
                $position->quantity(),
                $position->costBasis(),
                $position->realised(),
                $position->fees(),
                $price,
                $price === null ? null : $position->marketValue($price),
                $price === null ? null : $position->unrealised($price),
            );
            $views[] = $view;

            if ($totals !== null) {
                $totals = $this->addToTotals($totals, $view, $position, $currency, $missing);
            }
        }

        $complete = $totals !== null && $missing === [];

        return new ProfitAndLoss(
            $portfolio,
            $views,
            $complete ? $totals[0] : null,
            $complete ? $totals[1] : null,
            $complete ? $totals[2] : null,
            array_values(array_unique($missing)),
        );
    }

    /**
     * @param array{Money, Money, Money} $totals realised, unrealised, fees
     * @param list<string> $missing
     *
     * @return array{Money, Money, Money}
     */
    private function addToTotals(array $totals, PositionView $view, Position $position, Currency $currency, array &$missing): array
    {
        $rate = $position->quote->equals($currency) ? BigDecimal::one() : $this->prices->price($position->quote, $currency);

        if ($rate === null) {
            $missing[] = $position->quote->code . '/' . $currency->code;

            return $totals;
        }

        $convert = static fn(Money $amount): Money => $amount->convertedAt($rate, $currency);

        return [
            $totals[0]->plus($convert($view->realised)),
            $view->unrealised === null ? $totals[1] : $totals[1]->plus($convert($view->unrealised)),
            $totals[2]->plus($convert($view->fees)),
        ];
    }
}
