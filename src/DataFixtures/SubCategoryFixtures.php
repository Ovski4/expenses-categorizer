<?php

namespace App\DataFixtures;

use App\Entity\SubCategory;
use App\Entity\TopCategory;
use App\Entity\TransactionType;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Contracts\Translation\TranslatorInterface;

class SubCategoryFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    private TranslatorInterface $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    public static function getGroups(): array
    {
        return [DefaultGroupFixturesProvider::DEFAULT_GROUP];
    }

    public function getDependencies(): array
    {
        return [
            TopCategoryFixtures::class,
        ];
    }

    public function load(ObjectManager $manager): void
    {
        $subCategories = [
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Advance',
                'topCategoryName' => 'Advance',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Cash Withdrawal',
                'topCategoryName' => 'Cash Withdrawal',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Bond',
                'topCategoryName' => 'Accommodation',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Camping booking',
                'topCategoryName' => 'Accommodation',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Furnitures',
                'topCategoryName' => 'Accommodation',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Hotel, Airbnb...',
                'topCategoryName' => 'Accommodation',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Loan',
                'topCategoryName' => 'Accommodation',
                'fixed' => true,
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Power (Electricity, gas...)',
                'topCategoryName' => 'Accommodation',
                'fixed' => true,
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Rent',
                'topCategoryName' => 'Accommodation',
                'fixed' => true,
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Bicycle equipment',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Bicycle repair',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Camping equipment',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Cryptocurrency',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Kayaking',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Museum',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Night club',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Other activities',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Pool',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Sport extreme',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Sport event',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Sport field',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Sport gear',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Tour',
                'topCategoryName' => 'Activities',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Clothes',
                'topCategoryName' => 'Clothes',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Internet subscription',
                'topCategoryName' => 'Communication',
                'fixed' => true,
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Mobile subscription',
                'topCategoryName' => 'Communication',
                'fixed' => true,
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Games',
                'topCategoryName' => 'Culture',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Android app',
                'topCategoryName' => 'Culture',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Book',
                'topCategoryName' => 'Culture',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Music',
                'topCategoryName' => 'Culture',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Video games',
                'topCategoryName' => 'Culture',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Drinks',
                'topCategoryName' => 'Drinks',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Tech accessory',
                'topCategoryName' => 'Tech'],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Hosting',
                'topCategoryName' => 'Tech',
                'fixed' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Comfort',
                'topCategoryName' => 'Extras',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Leather goods',
                'topCategoryName' => 'Extras',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Art decoration',
                'topCategoryName' => 'Extras',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Fine',
                'topCategoryName' => 'Fees',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Bank fee',
                'topCategoryName' => 'Fees',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Condominium fees',
                'topCategoryName' => 'Fees',
                'fixed' => true,
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Post office fees',
                'topCategoryName' => 'Fees',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Property tax',
                'topCategoryName' => 'Fees',
                'fixed' => true,
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Tax',
                'topCategoryName' => 'Fees',
                'fixed' => true,
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Fees',
                'topCategoryName' => 'Fees',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Insurance',
                'topCategoryName' => 'Fees',
                'fixed' => true,
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Stamps',
                'topCategoryName' => 'Fees',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Bakery',
                'topCategoryName' => 'Food',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Fast food',
                'topCategoryName' => 'Food',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Ice creams',
                'topCategoryName' => 'Food',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Restaurant',
                'topCategoryName' => 'Food',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Supermarket and groceries',
                'topCategoryName' => 'Food',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Outdoor Market',
                'topCategoryName' => 'Food',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'For nothing',
                'topCategoryName' => 'For nothing',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Gifts',
                'topCategoryName' => 'Gifts',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Donation',
                'topCategoryName' => 'Gifts'],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Doctor, medical centre',
                'topCategoryName' => 'Health',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Pharmacy',
                'topCategoryName' => 'Health',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'House equipment',
                'topCategoryName' => 'House',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Plumbing',
                'topCategoryName' => 'House',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Payback',
                'topCategoryName' => 'Payback',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Hairdresser',
                'topCategoryName' => 'Personal care',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Laundry',
                'topCategoryName' => 'Personal care',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Shampoo',
                'topCategoryName' => 'Personal care',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Tissues',
                'topCategoryName' => 'Personal care',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Train',
                'topCategoryName' => 'Transport',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Tramway or subway',
                'topCategoryName' => 'Transport',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Bus',
                'topCategoryName' => 'Transport',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Ferry',
                'topCategoryName' => 'Transport',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Flight',
                'topCategoryName' => 'Transport',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Gasoline',
                'topCategoryName' => 'Transport',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Uber',
                'topCategoryName' => 'Transport',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Carpooling',
                'topCategoryName' => 'Transport',
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Car park',
                'topCategoryName' => 'Transport',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Highway toll',
                'topCategoryName' => 'Transport',
                'essential' => true,
            ],
            [
                'transactionType' => TransactionType::EXPENSES,
                'name' => 'Transfer',
                'topCategoryName' => 'Transfer',
            ],
            [
                'transactionType' => TransactionType::REVENUES,
                'name' => 'Transfer',
                'topCategoryName' => 'Transfer',
            ],
            [
                'transactionType' => TransactionType::REVENUES,
                'name' => 'Interest',
                'topCategoryName' => 'Interest',
            ],
            [
                'transactionType' => TransactionType::REVENUES,
                'name' => 'Payback',
                'topCategoryName' => 'Payback',
            ],
            [
                'transactionType' => TransactionType::REVENUES,
                'name' => 'Salary',
                'topCategoryName' => 'Salary',
                'fixed' => true,
            ],
            [
                'transactionType' => TransactionType::REVENUES,
                'name' => 'Rent',
                'topCategoryName' => 'Rent',
                'fixed' => true,
            ],
        ];

        foreach ($subCategories as $subCategoryItem) {
            $subCategory = new SubCategory();
            $topCategory = $manager
                ->getRepository(TopCategory::class)
                ->findOneBy([
                    'nameEn' => $subCategoryItem['topCategoryName'],
                    'transactionType' => $subCategoryItem['transactionType'],
                ])
            ;
            $subCategory
                ->setNameEn($subCategoryItem['name'])
                ->setNameFr($this->translator->trans($subCategoryItem['name'], locale: 'fr'))
                ->setTopCategory($topCategory)
                ->setFixed($subCategoryItem['fixed'] ?? false)
                ->setEssential($subCategoryItem['essential'] ?? false)
            ;
            $manager->persist($subCategory);
        }

        $manager->flush();
    }
}
