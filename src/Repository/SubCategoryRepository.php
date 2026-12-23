<?php

namespace App\Repository;

use App\Entity\SubCategory;
use App\Entity\TopCategory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SubCategory>
 *
 * @method SubCategory|null find($id, $lockMode = null, $lockVersion = null)
 * @method SubCategory|null findOneBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null)
 * @method SubCategory[]    findAll()
 * @method SubCategory[]    findBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null, $limit = null, $offset = null)
 */
class SubCategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SubCategory::class);
    }

    /**
     * Sorted by transaction type, then by name.
     */
    public function createSortedQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('s')
            ->addSelect('t')
            ->innerJoin('s.topCategory', 't')
            ->orderBy('t.transactionType', 'ASC')
            ->addOrderBy('s.'.SubCategory::getNameField(), 'ASC')
        ;
    }

    /**
     * @return array<string, SubCategory[]> indexed by the name of the top category
     */
    public function findByTransactionTypeGroupedByTopCategory(string $value): array
    {
        $subCategories = $this->createQueryBuilder('s')
            ->addSelect('t')
            ->innerJoin('s.topCategory', 't')
            ->where('t.transactionType = :type')
            ->setParameter('type', $value)
            ->orderBy('t.'.TopCategory::getNameField(), 'ASC')
            ->addOrderBy('s.'.SubCategory::getNameField(), 'ASC')
            ->getQuery()
            ->getResult()
        ;
        $grouped = [];

        foreach ($subCategories as $subCategory) {
            $grouped[$subCategory->getTopCategory()->getName()][] = $subCategory;
        }

        return $grouped;
    }
}
