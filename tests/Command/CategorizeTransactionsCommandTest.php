<?php

namespace App\Tests\Command;

use App\Entity\Account;
use App\Entity\SubCategory;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\TopCategory;
use App\Entity\Transaction;
use App\Entity\TransactionType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `app:categorize-transactions`, run against the test database.
 */
class CategorizeTransactionsCommandTest extends KernelTestCase
{
    private EntityManagerInterface $manager;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);

        $this->account = (new Account())->setName('Test account')->setCurrency('EUR');
        $this->manager->persist($this->account);

        $everyday = (new TopCategory())
            ->setName('Everyday')
            ->setTransactionType(TransactionType::EXPENSES);
        $this->manager->persist($everyday);

        $groceries = (new SubCategory())->setName('Groceries')->setTopCategory($everyday);
        $this->manager->persist($groceries);

        $this->manager->persist(
            (new SubCategoryTransactionRule())->setContains('biocoop')->setSubCategory($groceries)
        );
    }

    private function createTransaction(string $label): Transaction
    {
        $transaction = (new Transaction())
            ->setAccount($this->account)
            ->setLabel($label)
            ->setAmount(-42.1)
            ->setCreatedAt(new \DateTime('2025-04-02'));

        $this->manager->persist($transaction);

        return $transaction;
    }

    private function executeCommand(): CommandTester
    {
        $this->manager->flush();

        $application = new Application(self::$kernel);
        $tester = new CommandTester($application->find('app:categorize-transactions'));
        $tester->execute([]);

        return $tester;
    }

    public function testMatchingTransactionsAreCategorizedAndPrinted(): void
    {
        $biocoop = $this->createTransaction('CB BIOCOOP RENNES');
        $unknown = $this->createTransaction('Unknown shop');

        $tester = $this->executeCommand();

        $tester->assertCommandIsSuccessful();
        $this->assertSame(
            "Found sub category Groceries for transaction CB BIOCOOP RENNES (le 2025-04-02 00:00:00 -> -42.1 euros)\n",
            $tester->getDisplay()
        );

        $biocoopId = $biocoop->getId();
        $unknownId = $unknown->getId();
        $this->manager->clear();
        $this->assertSame(
            'Groceries',
            $this->manager->find(Transaction::class, $biocoopId)?->getSubCategory()?->getName()
        );
        $this->assertNull($this->manager->find(Transaction::class, $unknownId)?->getSubCategory());
    }

    public function testNothingIsPrintedWhenNoRuleMatches(): void
    {
        $this->createTransaction('Unknown shop');

        $tester = $this->executeCommand();

        $tester->assertCommandIsSuccessful();
        $this->assertSame('', $tester->getDisplay());
    }
}
