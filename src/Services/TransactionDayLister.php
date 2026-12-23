<?php

namespace App\Services;

use App\Dto\TransactionDaySection;
use App\Dto\TransactionListOverview;
use App\Entity\Transaction;
use Doctrine\ORM\QueryBuilder;

/**
 * Splits the result of a transaction query into days.
 *
 * The given query builders must alias the transaction as "transaction" and its
 * account as "account".
 */
class TransactionDayLister
{
    /**
     * @param Transaction[] $transactions
     *
     * @return array<string, TransactionDaySection> latest first
     */
    public function groupByDay(array $transactions): array
    {
        $days = [];

        foreach ($transactions as $transaction) {
            $date = $transaction->getCreatedAt()->format('Y-m-d');
            $days[$date] ??= new TransactionDaySection(new \DateTimeImmutable($date));
            $days[$date]->transactions[] = $transaction;
        }

        krsort($days);

        return $days;
    }

    public function getOverview(QueryBuilder $queryBuilder): TransactionListOverview
    {
        $rows = (clone $queryBuilder)
            ->select('SUBSTRING(transaction.createdAt, 1, 10) AS day')
            ->addSelect('account.currency AS currency')
            ->addSelect('COUNT(transaction.id) AS transactionCount')
            ->addSelect('SUM(CASE WHEN transaction.subCategory IS NULL THEN 1 ELSE 0 END) AS uncategorizedCount')
            ->addSelect('SUM(transaction.amount) AS total')
            ->groupBy('day')
            ->addGroupBy('account.currency')
            ->orderBy('day', 'desc')
            ->getQuery()
            ->getArrayResult()
        ;

        $overview = new TransactionListOverview();

        foreach ($rows as $row) {
            $overview->count += (int) $row['transactionCount'];
            $overview->uncategorizedCount += (int) $row['uncategorizedCount'];

            $day = $overview->days[$row['day']] ??= new TransactionDaySection(new \DateTimeImmutable($row['day']));
            $day->count += (int) $row['transactionCount'];
            $day->totals[(string) $row['currency']] = (float) $row['total'];
        }

        return $overview;
    }

    /**
     * Splits days into pages of about $transactionsPerPage transactions. A day is
     * never spread over two pages, otherwise its total would not match its rows.
     *
     * @param array<string, TransactionDaySection> $days
     *
     * @return list<non-empty-array<string, TransactionDaySection>>
     */
    public function paginate(array $days, int $transactionsPerPage): array
    {
        $pages = [];
        $page = [];
        $count = 0;

        foreach ($days as $date => $day) {
            if ([] !== $page && $count + $day->count > $transactionsPerPage) {
                $pages[] = $page;
                $page = [];
                $count = 0;
            }

            $page[$date] = $day;
            $count += $day->count;
        }

        if ([] !== $page) {
            $pages[] = $page;
        }

        return $pages;
    }

    /**
     * Loads the transactions of consecutive days, latest first.
     *
     * @param non-empty-array<string, TransactionDaySection> $days
     */
    public function load(QueryBuilder $queryBuilder, array $days): void
    {
        /** @var Transaction[] $transactions */
        $transactions = (clone $queryBuilder)
            ->andWhere('transaction.createdAt >= :firstDay')
            ->andWhere('transaction.createdAt < :dayAfterLast')
            ->setParameter('firstDay', $days[array_key_last($days)]->date)
            ->setParameter('dayAfterLast', $days[array_key_first($days)]->date->modify('+1 day'))
            ->getQuery()
            ->getResult()
        ;

        foreach ($transactions as $transaction) {
            $date = $transaction->getCreatedAt()->format('Y-m-d');

            // The day is missing if the transaction was added after the days were listed
            if (isset($days[$date])) {
                $days[$date]->transactions[] = $transaction;
            }
        }
    }
}
