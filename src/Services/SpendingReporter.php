<?php

namespace App\Services;

use App\Dto\SpendingReport;
use App\Entity\Account;
use App\Repository\TransactionRepository;

class SpendingReporter
{
    public function __construct(private readonly TransactionRepository $transactionRepository)
    {
    }

    /**
     * @param Account[]          $accounts
     * @param \DateTimeImmutable $from     first day of a month
     * @param \DateTimeImmutable $to       first day of the last month
     */
    public function report(array $accounts, \DateTimeImmutable $from, \DateTimeImmutable $to): SpendingReport
    {
        $months = [];
        for ($month = $from; $month <= $to; $month = $month->modify('+1 month')) {
            $months[] = $month->format('Y-m');
        }

        $report = new SpendingReport($months);

        foreach ($this->transactionRepository->sumByDayAndCategory($accounts, $from, $to->modify('last day of')) as $row) {
            $date = new \DateTimeImmutable($row['day']);
            $report->add(
                $date,
                $row['topCategoryId'],
                $row['subCategoryName'],
                (float) $row['spent'],
                (float) $row['received'],
            );

            if (null !== $row['fixed']) {
                $report->addToBudget($date, $row['fixed'], $row['essential'], (float) $row['spent']);
            }
        }

        $byTotal = fn (array $a, array $b) => array_sum($b) <=> array_sum($a);
        uasort($report->categories, $byTotal);
        foreach ($report->subCategories as &$subCategories) {
            uasort($subCategories, $byTotal);
        }

        return $report;
    }
}
