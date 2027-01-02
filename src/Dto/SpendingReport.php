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
     * @var array<'fixed'|'variable', array<'essential'|'optional', array<string, float>>> amounts spent by month, without what is not categorized
     */
    public array $budget;

    /**
     * @var array<string, array<int, float>> amounts spent by day of the month, indexed by month
     */
    private array $days = [];

    /**
     * @param string[] $months
     */
    public function __construct(array $months)
    {
        $this->spent = $this->received = $noMonths = array_fill_keys($months, 0.0);
        $this->budget = array_fill_keys(['fixed', 'variable'], ['essential' => $noMonths, 'optional' => $noMonths]);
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

    public function addToBudget(\DateTimeImmutable $date, bool $fixed, bool $essential, float $spent): void
    {
        $this->budget[$fixed ? 'fixed' : 'variable'][$essential ? 'essential' : 'optional'][$date->format('Y-m')] += $spent;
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
        $totals = [];
        foreach ($this->getActiveMonthsBefore($month) as $other) {
            $total = $this->getSpentSoFar($other, $lastDay);
            // The last day stands for the end of the month, even when the other month is longer
            $total[$lastDay - 1] = $this->spent[$other];
            $totals[] = $total;
        }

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
        $months = $this->getActiveMonthsBefore($month);

        return [] === $months ? null : array_sum(array_intersect_key($amounts, array_flip($months))) / count($months);
    }

    /**
     * Months when the accounts were not used would make the averages too low.
     *
     * @return string[]
     */
    public function getActiveMonthsBefore(string $month): array
    {
        return array_filter(
            $this->getMonths(),
            fn (string $other) => $other < $month && $this->spent[$other] + $this->received[$other] > 0
        );
    }
}
