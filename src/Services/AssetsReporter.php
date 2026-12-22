<?php

namespace App\Services;

use App\Dto\AssetsReport;
use App\Entity\Account;
use App\Repository\TransactionRepository;

class AssetsReporter
{
    private const MONTHS = 12;

    public function __construct(private readonly TransactionRepository $transactionRepository)
    {
    }

    /**
     * Currencies are never added together.
     *
     * @param Account[] $accounts
     *
     * @return array<string, AssetsReport> indexed by currency
     */
    public function report(array $accounts): array
    {
        $amounts = [];
        foreach ($this->transactionRepository->sumByAccountAndMonth($accounts) as $row) {
            $amounts[$row['account']][$row['month']] = (float) $row['amount'];
        }

        $accountsByCurrency = [];
        foreach ($accounts as $account) {
            $accountsByCurrency[(string) $account->getCurrency()][] = $account;
        }

        $reports = array_map(fn (array $accounts) => $this->reportCurrency($accounts, $amounts), $accountsByCurrency);

        // Every account of a currency may have been closed for long
        return array_filter($reports, fn (AssetsReport $report) => $report->hasHistory());
    }

    /**
     * @param Account[]                           $accounts
     * @param array<string, array<string, float>> $amounts  indexed by account id, then by month
     */
    private function reportCurrency(array $accounts, array $amounts): AssetsReport
    {
        $ids = array_map(fn (Account $account) => $account->getId(), $accounts);
        $report = new AssetsReport($this->getMonths(array_intersect_key($amounts, array_flip($ids))));
        $lastYear = (new \DateTimeImmutable('last year'))->format('Y-12');

        foreach ($accounts as $account) {
            $accountAmounts = $amounts[$account->getId()] ?? [];
            $balance = $account->getStartingBalance() + array_sum($accountAmounts);
            $change = $balance - $this->getBalance($account, $accountAmounts, $lastYear);

            $report->balance += $balance;
            $report->change += $change;
            $report->accounts[] = ['account' => $account, 'balance' => $balance, 'change' => $change];

            $kind = $account->getType()->isForSpending() ? AssetsReport::CHECKING_AND_CREDIT : $account->getType()->getLabel();
            foreach ($report->months as $month) {
                $report->history[$kind][$month] = ($report->history[$kind][$month] ?? 0.0) + $this->getBalance($account, $accountAmounts, $month);
            }
        }

        return $report;
    }

    /**
     * @param array<string, float> $amounts indexed by month
     */
    private function getBalance(Account $account, array $amounts, string $month): float
    {
        return $account->getStartingBalance() + array_sum(array_filter($amounts, fn (string $other) => $other <= $month, ARRAY_FILTER_USE_KEY));
    }

    /**
     * @param array<string, array<string, float>> $amounts indexed by account id, then by month
     *
     * @return string[] the last months, starting at the first one with a transaction
     */
    private function getMonths(array $amounts): array
    {
        $months = [];
        for ($i = self::MONTHS - 1; $i >= 0; --$i) {
            $months[] = (new \DateTimeImmutable('first day of this month'))->modify("-$i months")->format('Y-m');
        }

        $firstMonth = min([...array_keys(array_merge(...array_values($amounts))), end($months)]);

        return array_values(array_filter($months, fn (string $month) => $month >= $firstMonth));
    }
}
