<?php

namespace App\Repository;

use App\Entity\Account;
use App\Entity\SubCategory;
use App\Entity\Tag;
use App\Entity\TopCategory;
use App\Entity\Transaction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Transaction>
 *
 * @method Transaction|null find($id, $lockMode = null, $lockVersion = null)
 * @method Transaction|null findOneBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null)
 * @method Transaction[]    findAll()
 * @method Transaction[]    findBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null, $limit = null, $offset = null)
 */
class TransactionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transaction::class);
    }

    public function exists(Transaction $transaction): bool
    {
        $result = $this->createQueryBuilder('t')
            ->andWhere('t.account = :account')
            ->andWhere('t.label = :label')
            ->andWhere('t.createdAt = :createdAt')
            ->andWhere('t.amount = :amount')
            ->setParameter('account', $transaction->getAccount())
            ->setParameter('label', $transaction->getLabel())
            ->setParameter('amount', $transaction->getAmount())
            ->setParameter('createdAt', $transaction->getCreatedAt()->format('Y-m-d'))
            ->getQuery()
            ->getResult()
        ;

        return empty($result) ? false : true;
    }

    /**
     * @return Transaction[]
     */
    public function findByTopCategory(TopCategory $topCategory): array
    {
        $results = $this->createQueryBuilder('t')
            ->join('t.subCategory', 'sc')
            ->where('sc.topCategory = :topCategory')
            ->setParameter('topCategory', $topCategory)
            ->getQuery()
            ->getResult()
        ;

        return $results;
    }

    /**
     * @return Transaction[]
     */
    public function findAllNotManuallyCategorized(): array
    {
        $results = $this->createQueryBuilder('t')
            ->where('t.categorizedManually = :categorizedManually')
            ->setParameter('categorizedManually', false)
            ->getQuery()
            ->getResult()
        ;

        return $results;
    }

    /**
     * What a rule needs to be checked, without loading the transactions.
     *
     * @return array<int, array{id: string, label: string, amount: float, categorizedManually: bool}> latest first
     */
    public function findAllToMatch(): array
    {
        return $this->createQueryBuilder('t')
            ->select('t.id', 't.label', 't.amount', 't.categorizedManually')
            ->orderBy('t.createdAt', 'desc')
            ->addOrderBy('t.label', 'asc')
            ->getQuery()
            ->getArrayResult()
        ;
    }

    /**
     * @return Transaction[] latest first
     */
    public function findUncategorized(): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('account')
            ->leftJoin('t.account', 'account')
            ->where('t.subCategory IS NULL')
            ->orderBy('t.createdAt', 'desc')
            ->addOrderBy('t.label', 'asc')
            ->getQuery()
            ->getResult()
        ;
    }

    public function getBalanceByAccount(Account $account): float
    {
        $sum = $this->createQueryBuilder('t')
            ->where('t.account = :account')
            ->setParameter('account', $account)
            ->select('SUM(t.amount) as amount_sum')
            ->getQuery()
            ->getSingleScalarResult()
        ;

        return $account->getStartingBalance() + (float) ($sum ?? 0);
    }

    /**
     * @param Account[] $accounts
     *
     * @return array{first: string, last: string}|null the dates of the first and last transactions
     */
    public function findDateRange(array $accounts): ?array
    {
        $range = $this->createQueryBuilder('t')
            ->select('MIN(t.createdAt) AS first', 'MAX(t.createdAt) AS last')
            ->where('t.account IN (:accounts)')
            ->setParameter('accounts', $accounts)
            ->getQuery()
            ->getSingleResult()
        ;

        return null === $range['first'] ? null : $range;
    }

    /**
     * @param Account[] $accounts
     *
     * @return array<array{account: string, month: string, amount: float}>
     */
    public function sumByAccountAndMonth(array $accounts): array
    {
        return $this->createQueryBuilder('t')
            ->select('IDENTITY(t.account) AS account', 'SUBSTRING(t.createdAt, 1, 7) AS month', 'SUM(t.amount) AS amount')
            ->where('t.account IN (:accounts)')
            ->setParameter('accounts', $accounts)
            ->groupBy('account', 'month')
            ->getQuery()
            ->getArrayResult()
        ;
    }

    /**
     * Expenses and revenues are summed apart.
     *
     * @param Account[] $accounts
     *
     * @return array<array{day: string, topCategoryId: ?string, subCategoryName: ?string, fixed: ?bool, essential: ?bool, spent: float, received: float}>
     */
    public function sumByDayAndCategory(array $accounts, \DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $subCategoryName = 'subCategory.'.SubCategory::getNameField();

        return $this->createSpendingQueryBuilder($accounts, $from, $to)
            ->select('SUBSTRING(t.createdAt, 1, 10) AS day')
            ->addSelect('topCategory.id AS topCategoryId', $subCategoryName.' AS subCategoryName', 'subCategory.fixed', 'subCategory.essential')
            ->addSelect('SUM(CASE WHEN t.amount < 0 THEN -t.amount ELSE 0 END) AS spent')
            ->addSelect('SUM(CASE WHEN t.amount > 0 THEN t.amount ELSE 0 END) AS received')
            ->groupBy('day', 'topCategory.id', $subCategoryName, 'subCategory.fixed', 'subCategory.essential')
            ->getQuery()
            ->getArrayResult()
        ;
    }

    /**
     * @param Account[] $accounts
     *
     * @return Transaction[]
     */
    public function findBiggestExpenses(array $accounts, \DateTimeInterface $from, \DateTimeInterface $to, int $limit): array
    {
        return $this->createSpendingQueryBuilder($accounts, $from, $to)
            ->addSelect('subCategory', 'topCategory')
            ->andWhere('t.amount < 0')
            ->orderBy('t.amount', 'asc')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult()
        ;
    }

    /**
     * @param Account[] $accounts
     */
    private function createSpendingQueryBuilder(array $accounts, \DateTimeInterface $from, \DateTimeInterface $to): QueryBuilder
    {
        return $this->createQueryBuilder('t')
            ->leftJoin('t.subCategory', 'subCategory')
            ->leftJoin('subCategory.topCategory', 'topCategory')
            ->where('t.account IN (:accounts)')
            ->andWhere('t.createdAt BETWEEN :from AND :to')
            ->andWhere('topCategory.id IS NULL OR topCategory.excludedFromGraphs = false')
            ->setParameter('accounts', $accounts)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
        ;
    }

    public function getBalanceByTag(Tag $tag): float
    {
        $queryBUilder = $this->createQueryBuilder('t');

        $sum = $queryBUilder->innerJoin('t.tags', 'tags', Join::WITH, $queryBUilder->expr()->eq('tags.id', ':tag'))
            ->setParameter('tag', $tag->getId())
            ->select('SUM(t.amount) as amount_sum')
            ->getQuery()
            ->getSingleScalarResult()
        ;

        return (float) ($sum ?? 0);
    }
}
