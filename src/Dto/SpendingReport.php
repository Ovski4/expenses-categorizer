<?php

namespace App\Dto;

/**
 * What was spent and received each month. Months look like 2026-12, amounts are positive.
 */
class SpendingReport
{
    public const UNCATEGORIZED = '';

    /**
     * @var array<string, float> indexed by month
     */
    public array $spent = [];

    /**
     * @var array<string, float> indexed by month
     */
    public array $received = [];

    /**
     * @var array<string, array<string, float>> amounts spent by month, indexed by top category id
     */
    public array $categories = [];

    /**
     * @var array<string, array<string, array<string, float>>> same as above, then indexed by sub category name
     */
    public array $subCategories = [];

    /**
     * @var array<string, array<int, float>> amounts spent by day of the month, indexed by month
     */
    private array $days = [];

    /**
     * @param string[] $months
     */
    public function __construct(array $months)
    {
        $this->spent = $this->received = array_fill_keys($months, 0.0);
    }

    public function add(\DateTimeImmutable $date, ?string $topCategoryId, ?string $subCategoryName, float $spent, float $received): void
    {
        $month = $date->format('Y-m');
        $day = (int) $date->format('j');
        $this->received[$month] += $received;

        if (0.0 === $spent) {
            return;
        }

        $id = $topCategoryId ?? self::UNCATEGORIZED;
        $noMonths = array_fill_keys(array_keys($this->spent), 0.0);
        $this->categories[$id] ??= $noMonths;
        $this->subCategories[$id][(string) $subCategoryName] ??= $noMonths;

        $this->spent[$month] += $spent;
        $this->categories[$id][$month] += $spent;
        $this->subCategories[$id][(string) $subCategoryName][$month] += $spent;
        $this->days[$month][$day] = ($this->days[$month][$day] ?? 0.0) + $spent;
    }

    /**
     * @return string[]
     */
    public function getMonths(): array
    {
        return array_keys($this->spent);
    }

    /**
     * Sub categories are sorted by total, biggest first.
     *
     * @return array<string, float> what the ones after the $skipped first add up to, by month. Empty when there is none.
     */
    public function getOtherSubCategories(string $topCategoryId, int $skipped): array
    {
        $others = array_slice($this->subCategories[$topCategoryId], $skipped);
        $totals = [];

        foreach ([] === $others ? [] : $this->getMonths() as $month) {
            $totals[$month] = array_sum(array_column($others, $month));
        }

        return $totals;
    }

    /**
     * @return list<float> the total spent since the start of the month, on each day
     */
    public function getSpentSoFar(string $month, int $lastDay): array
    {
        $total = 0.0;
        $totals = [];

        for ($day = 1; $day <= $lastDay; ++$day) {
            $totals[] = $total += $this->days[$month][$day] ?? 0.0;
        }

        return $totals;
    }

    /**
     * @return list<float> same as above, on average over the months before the given one
     */
    public function getUsuallySpentSoFar(string $month, int $lastDay): array
    {
        $months = array_filter($this->getMonths(), fn (string $other) => $other < $month);
        $totals = array_map(fn (string $other) => $this->getSpentSoFar($other, $lastDay), $months);

        return [] === $totals ? [] : array_map(
            fn (int $day) => array_sum(array_column($totals, $day)) / count($totals),
            range(0, $lastDay - 1)
        );
    }

    /**
     * @param array<string, float> $amounts indexed by month
     *
     * @return float|null null when there is no month before the given one
     */
    public function getAverageBefore(string $month, array $amounts): ?float
    {
        $amounts = array_filter($amounts, fn (string $other) => $other < $month, ARRAY_FILTER_USE_KEY);

        return [] === $amounts ? null : array_sum($amounts) / count($amounts);
    }
}
