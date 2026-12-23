<?php

namespace App\DataFixtures;

use App\Entity\Account;
use App\Entity\AccountType;
use App\Entity\SubCategory;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\Transaction;
use App\Entity\TransactionType;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Two years of invented accounts, rules and transactions, up to today.
 *
 * The transactions of the last days are left to categorize.
 */
class DemoFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    private const MONTHS = 24;
    private const DAYS_TO_CATEGORIZE = 4;

    private const CHECKING = 'Current account';
    private const CARD = 'Credit card';
    private const SAVINGS = 'Savings account';
    private const PORTFOLIO = 'Stock portfolio';

    private const ACCOUNTS = [
        self::CHECKING => [AccountType::Checking, 2400],
        self::CARD => [AccountType::CreditCard, 0],
        self::SAVINGS => [AccountType::Savings, 6500],
        self::PORTFOLIO => [AccountType::Investment, 4000],
    ];

    /** Paid every month: day, label, amount and sub category */
    private const MONTHLY = [
        [1, 'MAPLE RESIDENCE RENT', -890, 'Rent'],
        [2, 'ACME CORP SALARY', 2950, 'Salary'],
        [4, 'HOME INSURANCE', -41.5, 'Insurance'],
        [8, 'FIBRENET INTERNET', -29.99, 'Internet subscription'],
        [9, 'MOBILO PLAN', -12.99, 'Mobile subscription'],
    ];

    /** Paid by card on random days: labels, sub category, lowest and highest amounts, lowest and highest times a month */
    private const RANDOM = [
        [['GREENLEAF MARKET', 'CORNER GROCERY', 'FRESH & CO SUPERMARKET'], 'Supermarket and groceries', 24, 82, 5, 7],
        [['OLD MILL BAKERY', 'DAILY LOAF BAKERY'], 'Bakery', 3, 11, 3, 5],
        [['TRATTORIA ROMA', 'LITTLE BISTRO', 'SUSHI GARDEN'], 'Restaurant', 18, 56, 2, 4],
        [['CITY FUEL STATION'], 'Gasoline', 38, 64, 1, 3],
        [['NATIONAL RAIL'], 'Train', 19, 74, 0, 2],
        [['CENTRAL PHARMACY'], 'Pharmacy', 6, 29, 0, 2],
        [['READERS BOOKSHOP'], 'Book', 11, 34, 0, 2],
        [['URBAN OUTFIT STORE'], 'Clothes', 29, 118, 0, 1],
        [['HAIR STUDIO'], 'Hairdresser', 22, 38, 0, 1],
        [['CITY SWIMMING POOL'], 'Pool', 5, 14, 0, 2],
        [['DIY WAREHOUSE'], 'House equipment', 20, 140, 0, 1],
    ];

    /** Paid once a year: month, day, label, amount and sub category */
    private const YEARLY = [
        [5, 20, 'TAX REFUND', 310, 'Payback'],
        [7, 6, 'BLUE SKY AIRLINE', -346, 'Flight'],
        [7, 14, 'SEASIDE HOTEL', -624, 'Hotel, Airbnb...'],
        [10, 15, 'PROPERTY TAX OFFICE', -412, 'Property tax'],
        [12, 13, 'TOY & GIFT SHOP', -168, 'Gifts'],
    ];

    /** Text of the label and sub category */
    private const RULES = [
        'RESIDENCE' => 'Rent',
        'FIBRENET' => 'Internet subscription',
        'MOBILO' => 'Mobile subscription',
        'MARKET' => 'Supermarket and groceries',
        'GROCERY' => 'Supermarket and groceries',
        'BAKERY' => 'Bakery',
        'BISTRO' => 'Restaurant',
        'TRATTORIA' => 'Restaurant',
        'SUSHI' => 'Restaurant',
        'FUEL' => 'Gasoline',
        'NATIONAL RAIL' => 'Train',
        'PHARMACY' => 'Pharmacy',
        'BOOKSHOP' => 'Book',
    ];

    private ObjectManager $manager;

    /** @var array<string, Account> */
    private array $accounts = [];

    /** @var array<string, array<string, SubCategory>> indexed by transaction type and name */
    private array $subCategories = [];

    public static function getGroups(): array
    {
        return ['demo'];
    }

    public function getDependencies(): array
    {
        return [SubCategoryFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $this->manager = $manager;
        mt_srand(1); // The same amounts on each load

        foreach ($manager->getRepository(SubCategory::class)->findAll() as $subCategory) {
            $this->subCategories[$subCategory->getTransactionType()][$subCategory->getNameEn()] = $subCategory;
        }

        foreach (self::ACCOUNTS as $name => [$type, $startingBalance]) {
            $this->accounts[$name] = (new Account())->setName($name)->setCurrency('EUR')->setType($type)->setStartingBalance($startingBalance);
            $manager->persist($this->accounts[$name]);
        }

        foreach (self::RULES as $contains => $subCategory) {
            $manager->persist((new SubCategoryTransactionRule())
                ->setContains($contains)
                ->setSubCategory($this->subCategories[TransactionType::EXPENSES][$subCategory]));
        }

        $cardSpending = 0;

        for ($i = self::MONTHS - 1; $i >= 0; --$i) {
            $month = new \DateTimeImmutable("first day of this month midnight -$i months");
            $this->addTransfer($month, 3, 'CREDIT CARD PAYMENT', $cardSpending, self::CARD);
            $cardSpending = $this->addMonth($month);
        }

        $manager->flush();
    }

    /**
     * @return float what was spent with the card
     */
    private function addMonth(\DateTimeImmutable $month): float
    {
        $number = (int) $month->format('n');
        $cardSpending = 0;

        foreach (self::MONTHLY as [$day, $label, $amount, $subCategory]) {
            $this->addTransaction($month, $day, $label, $amount, self::CHECKING, $subCategory);
        }

        foreach (self::YEARLY as [$yearlyMonth, $day, $label, $amount, $subCategory]) {
            if ($yearlyMonth === $number) {
                $this->addTransaction($month, $day, $label, $amount, self::CHECKING, $subCategory);
            }
        }

        foreach (self::RANDOM as [$labels, $subCategory, $lowest, $highest, $fewest, $most]) {
            for ($times = mt_rand($fewest, $most); $times > 0; --$times) {
                $amount = mt_rand($lowest * 100, $highest * 100) / 100;
                $cardSpending += $amount;
                $this->addTransaction($month, mt_rand(1, 28), $labels[array_rand($labels)], -$amount, self::CARD, $subCategory);
            }
        }

        // Heating costs more in winter
        $power = in_array($number, [12, 1, 2], true) ? 118 : 52;
        $this->addTransaction($month, 5, 'CITY POWER', -$power, self::CHECKING, 'Power (Electricity, gas...)');

        $this->addTransfer($month, 10, 'TRANSFER TO SAVINGS', 600, self::SAVINGS);
        $this->addTransfer($month, 12, 'TRANSFER TO PORTFOLIO', 150, self::PORTFOLIO);

        if (0 === $number % 6) {
            $this->addTransaction($month, 20, 'SAVINGS INTEREST', 110, self::SAVINGS, 'Interest');
        }

        return $cardSpending;
    }

    /**
     * Moves money from the checking account to another one.
     */
    private function addTransfer(\DateTimeImmutable $month, int $day, string $label, float $amount, string $account): void
    {
        if ($amount > 0) {
            $this->addTransaction($month, $day, $label, -$amount, self::CHECKING, 'Transfer');
            $this->addTransaction($month, $day, $label, $amount, $account, 'Transfer');
        }
    }

    private function addTransaction(\DateTimeImmutable $month, int $day, string $label, float $amount, string $account, string $subCategory): void
    {
        $date = $month->modify(sprintf('+%d days', $day - 1));

        if ($date > new \DateTimeImmutable('today')) {
            return;
        }

        $isCategorized = $date <= new \DateTimeImmutable(sprintf('today -%d days', self::DAYS_TO_CATEGORIZE));
        $type = $amount > 0 ? TransactionType::REVENUES : TransactionType::EXPENSES;

        $this->manager->persist((new Transaction())
            ->setAccount($this->accounts[$account])
            ->setLabel($label)
            ->setAmount($amount)
            ->setCreatedAt(\DateTime::createFromImmutable($date))
            ->setSubCategory($isCategorized ? $this->subCategories[$type][$subCategory] : null));
    }
}
