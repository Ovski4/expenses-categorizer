<?php

namespace App\Repository;

use App\Entity\Account;
use App\Entity\Transaction;
use App\Exception\AccountNotFoundException;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Account>
 *
 * @method Account|null find($id, $lockMode = null, $lockVersion = null)
 * @method Account|null findOneBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null)
 * @method Account[]    findAll()
 * @method Account[]    findBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null, $limit = null, $offset = null)
 */
class AccountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Account::class);
    }

    /**
     * @throws AccountNotFoundException
     */
    public function findByAliasOrName(string $search): Account
    {
        return $this->findOneBy(['name' => $search])
            ?? $this->createAliasQueryBuilder($search)->getQuery()->getOneOrNullResult()
            ?? throw new AccountNotFoundException($search);
    }

    /**
     * Leaves out the accounts not open today according to their dates, and the empty
     * ones, unless they were used lately, like a credit card that was just paid off.
     *
     * @return Account[] last used first
     */
    public function findOpen(): array
    {
        return $this->createQueryBuilder('a')
            ->leftJoin(Transaction::class, 't', Join::ON, 't.account = a')
            ->where('a.openedAt IS NULL OR a.openedAt <= :today')
            ->andWhere('a.closedAt IS NULL OR a.closedAt >= :today')
            ->setParameter('today', new \DateTimeImmutable('today'))
            ->groupBy('a.id')
            ->having('ABS(a.startingBalance + COALESCE(SUM(t.amount), 0)) >= 0.005')
            ->orHaving('MAX(t.createdAt) >= :recently')
            ->setParameter('recently', new \DateTimeImmutable('-3 months'))
            ->addSelect('MAX(t.createdAt) AS HIDDEN lastUsedAt')
            ->orderBy('lastUsedAt', 'desc')
            ->getQuery()
            ->getResult()
        ;
    }

    public function findWithAliasExceptAccount(string $alias, ?string $skipAccountId): ?Account
    {
        $queryBuilder = $this->createAliasQueryBuilder($alias);

        if (null !== $skipAccountId) {
            $queryBuilder
                ->andWhere('a.id != :skipAccountId')
                ->setParameter('skipAccountId', $skipAccountId)
            ;
        }

        return $queryBuilder
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    /**
     * Aliases are stored in a single column, separated by commas.
     */
    private function createAliasQueryBuilder(string $alias): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->where("CONCAT(',', a.aliases, ',') LIKE :alias")
            ->setParameter('alias', '%,'.addcslashes($alias, '%_\\').',%')
        ;
    }
}
