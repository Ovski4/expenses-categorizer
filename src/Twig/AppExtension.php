<?php

namespace App\Twig;

use App\Services\CategoryColors;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Intl\Currencies;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

class AppExtension extends AbstractExtension
{
    public function __construct(
        private readonly CategoryColors $categoryColors,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('money', $this->formatMoney(...)),
            new TwigFilter('signed_money', $this->formatSignedMoney(...)),
            new TwigFilter('localized_date', $this->formatDate(...)),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('category_color', $this->categoryColors->getColor(...)),
        ];
    }

    public function formatMoney(float $amount, ?string $currency): string
    {
        $formatter = new \NumberFormatter($this->getLocale(), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, 2);
        // Sums of floats can end up being -0.0000001
        $number = str_replace('-', '−', (string) $formatter->format(round($amount, 2) + 0.0));

        if (null === $currency || '' === $currency) {
            return $number;
        }

        $symbol = Currencies::exists($currency) ? Currencies::getSymbol($currency, $this->getLocale()) : $currency;

        return $number."\u{a0}".$symbol;
    }

    public function formatSignedMoney(float $amount, ?string $currency): string
    {
        return (round($amount, 2) > 0 ? '+' : '').$this->formatMoney($amount, $currency);
    }

    /**
     * @param string $pattern an ICU date pattern
     */
    public function formatDate(\DateTimeInterface $date, string $pattern): string
    {
        $formatter = new \IntlDateFormatter(
            $this->getLocale(),
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            $date->getTimezone(),
            null,
            $pattern
        );
        $formatted = (string) $formatter->format($date);

        return mb_strtoupper(mb_substr($formatted, 0, 1)).mb_substr($formatted, 1);
    }

    private function getLocale(): string
    {
        return $this->requestStack->getCurrentRequest()?->getLocale() ?? \Locale::getDefault();
    }
}
