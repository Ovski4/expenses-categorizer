<?php

namespace App\DataFixtures;

use App\Entity\TopCategory;
use App\Entity\TransactionType;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Contracts\Translation\TranslatorInterface;

class TopCategoryFixtures extends Fixture
{
    private TranslatorInterface $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    public function load(ObjectManager $manager): void
    {
        $topCategoryArray = [
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Advance',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Cash Withdrawal',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Accommodation',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Clothes',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Communication',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Culture',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Drinks',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Tech',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Extras',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Fees',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Food',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'For nothing',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Gifts',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Health',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'House',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Payback',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Personal care',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Transport',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Transfer',
                'excludedFromGraphs' => true,
            ],
            [
                'transactionType' => TransactionType::REVENUES,
                'name' => 'Transfer',
                'excludedFromGraphs' => true,
            ],
            [
                'transactionType' => TransactionType::REVENUES,
                'name' => 'Interest',
            ],
            [
                'transactionType' => TransactionType::REVENUES,
                'name' => 'Payback',
            ],
            [
                'transactionType' => TransactionType::REVENUES,
                'name' => 'Salary',
            ],
            [
                'transactionType' => TransactionType::REVENUES,
                'name' => 'Rent',
            ],
        ];

        foreach ($topCategoryArray as $topCategoryItem) {
            $topCategory = new TopCategory();
            $topCategory
                ->setNameEn($topCategoryItem['name'])
                ->setNameFr($this->translator->trans($topCategoryItem['name'], locale: 'fr'))
                ->setTransactionType($topCategoryItem['transactionType'])
                ->setExcludedFromGraphs($topCategoryItem['excludedFromGraphs'] ?? false)
            ;
            $manager->persist($topCategory);
        }

        $manager->flush();
    }
}
