<?php

namespace App\Repository;

use App\Entity\SubCategory;
use App\Entity\TopCategory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TopCategory>
 *
 * @method TopCategory|null find($id, $lockMode = null, $lockVersion = null)
 * @method TopCategory|null findOneBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null)
 * @method TopCategory[]    findAll()
 * @method TopCategory[]    findBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null, $limit = null, $offset = null)
 */
class TopCategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TopCategory::class);
    }

    /**
     * Sorted by transaction type, then by name.
     */
    public function createSortedQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('t')
            ->orderBy('t.transactionType', 'ASC')
            ->addOrderBy('t.'.TopCategory::getNameField(), 'ASC')
        ;
    }

    /**
     * @return TopCategory[] with their sub categories, both sorted by name
     */
    public function findAllWithSubCategories(): array
    {
        return $this->createSortedQueryBuilder()
            ->addSelect('s')
            ->leftJoin('t.subCategories', 's')
            ->addOrderBy('s.'.SubCategory::getNameField(), 'ASC')
            ->getQuery()
            ->getResult()
        ;
    }
}
