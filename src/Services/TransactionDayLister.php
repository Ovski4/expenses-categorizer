<?php

namespace App\Services;

use App\Dto\TransactionDay;
use App\Dto\TransactionSummary;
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
    public function summarize(QueryBuilder $queryBuilder): TransactionSummary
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

        $summary = new TransactionSummary();

        foreach ($rows as $row) {
            $summary->count += (int) $row['transactionCount'];
            $summary->uncategorizedCount += (int) $row['uncategorizedCount'];

            $day = $summary->days[$row['day']] ??= new TransactionDay(new \DateTimeImmutable($row['day']));
            $day->count += (int) $row['transactionCount'];
            $day->totals[(string) $row['currency']] = (float) $row['total'];
        }

        return $summary;
    }

    /**
     * Splits days into pages of about $transactionsPerPage transactions. A day is
     * never spread over two pages, otherwise its total would not match its rows.
     *
     * @param array<string, TransactionDay> $days
     *
     * @return list<non-empty-list<TransactionDay>>
     */
    public function paginate(array $days, int $transactionsPerPage): array
    {
        $pages = [];
        $page = [];
        $count = 0;

        foreach ($days as $day) {
            if ([] !== $page && $count + $day->count > $transactionsPerPage) {
                $pages[] = $page;
                $page = [];
                $count = 0;
            }

            $page[] = $day;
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
     * @param non-empty-list<TransactionDay> $days
     */
    public function load(QueryBuilder $queryBuilder, array $days): void
    {
        /** @var Transaction[] $transactions */
        $transactions = (clone $queryBuilder)
            ->andWhere('transaction.createdAt >= :firstDay')
            ->andWhere('transaction.createdAt < :dayAfterLast')
            ->setParameter('firstDay', $days[count($days) - 1]->date)
            ->setParameter('dayAfterLast', $days[0]->date->modify('+1 day'))
            ->getQuery()
            ->getResult()
        ;

        $daysByDate = [];
        foreach ($days as $day) {
            $daysByDate[$day->date->format('Y-m-d')] = $day;
        }

        foreach ($transactions as $transaction) {
            $daysByDate[$transaction->getCreatedAt()->format('Y-m-d')]->transactions[] = $transaction;
        }
    }
}
