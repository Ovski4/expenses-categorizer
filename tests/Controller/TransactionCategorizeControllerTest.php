<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Entity\SubCategory;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\TopCategory;
use App\Entity\Transaction;
use App\Entity\TransactionType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The "categorize transactions from rules" page, submitted without the web
 * socket (the fallback the page uses when the socket cannot be opened).
 */
class TransactionCategorizeControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $manager;

    private Account $account;

    private SubCategory $groceries;

    private SubCategory $rent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);

        $this->account = (new Account())->setName('Test account')->setCurrency('EUR');
        $this->manager->persist($this->account);

        $everyday = (new TopCategory())
            ->setName('Everyday')
            ->setTransactionType(TransactionType::EXPENSES);
        $this->manager->persist($everyday);

        $this->groceries = (new SubCategory())->setName('Groceries')->setTopCategory($everyday);
        $this->rent = (new SubCategory())->setName('Rent')->setTopCategory($everyday);
        $this->manager->persist($this->groceries);
        $this->manager->persist($this->rent);

        $this->createRule('biocoop', $this->groceries);
    }

    private function createRule(string $contains, SubCategory $subCategory): SubCategoryTransactionRule
    {
        $rule = (new SubCategoryTransactionRule())
            ->setContains($contains)
            ->setSubCategory($subCategory);

        $this->manager->persist($rule);

        return $rule;
    }

    private function createTransaction(string $label, ?SubCategory $subCategory = null): Transaction
    {
        $transaction = (new Transaction())
            ->setAccount($this->account)
            ->setLabel($label)
            ->setAmount(-42.1)
            ->setCreatedAt(new \DateTime('2025-04-02'));

        if (null !== $subCategory) {
            $transaction->setSubCategory($subCategory);
        }

        $this->manager->persist($transaction);

        return $transaction;
    }

    /**
     * Flushes what the test prepared, then submits the page.
     */
    private function categorize(): Crawler
    {
        $this->manager->flush();

        $crawler = $this->client->request('PATCH', '/transaction/categorize');
        $this->assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * The sub category as stored in the database, not as left in memory.
     */
    private function getStoredSubCategoryName(Transaction $transaction): ?string
    {
        $this->manager->clear();
        $stored = $this->manager->find(Transaction::class, $transaction->getId());

        return $stored?->getSubCategory()?->getName();
    }

    public function testAnUncategorizedTransactionMatchingARuleIsCategorized(): void
    {
        $transaction = $this->createTransaction('CB BIOCOOP RENNES');

        $crawler = $this->categorize();

        $rows = $crawler->filter('.categorized tr.transaction');
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Cb biocoop rennes', $rows->text());
        $this->assertSame('Groceries', $rows->filter('td.sub-category-cell')->text());
        $this->assertSame('Groceries', $this->getStoredSubCategoryName($transaction));
    }

    public function testAChangedCategoryIsShownWithTheOldOne(): void
    {
        $transaction = $this->createTransaction('CB BIOCOOP RENNES', $this->rent);

        $crawler = $this->categorize();

        $this->assertSame('Rent -> Groceries', $crawler->filter('.categorized td.sub-category-cell')->text());
        // The "old -> new" text is display only: it must not rename the sub category.
        $this->assertSame('Groceries', $this->getStoredSubCategoryName($transaction));
    }

    public function testAManuallyCategorizedTransactionIsLeftAlone(): void
    {
        $transaction = $this->createTransaction('CB BIOCOOP RENNES', $this->rent);
        $transaction->setCategorizedManually(true);

        $crawler = $this->categorize();

        $this->assertSame('No transaction categorized', $crawler->filter('.nothing-categorized')->text());
        $this->assertSame('Rent', $this->getStoredSubCategoryName($transaction));
    }

    public function testATransactionMatchingNoRuleIsListedSeparately(): void
    {
        $transaction = $this->createTransaction('Unknown shop');

        $crawler = $this->categorize();

        $this->assertSame('No transaction categorized', $crawler->filter('.nothing-categorized')->text());
        $this->assertStringContainsString('Unknown shop', $crawler->filter('.unmatched tr.transaction')->text());
        $this->assertSame(
            '/sub/category/transaction/rule/new?transaction='.$transaction->getId(),
            $crawler->filter('.unmatched .sub-category-cell a')->attr('href')
        );
        $this->assertNull($this->getStoredSubCategoryName($transaction));
    }

    public function testOnlyTheLatestUnmatchedTransactionsAreListed(): void
    {
        for ($i = 1; $i <= 22; ++$i) {
            $this->createTransaction("Shop $i")->setCreatedAt(new \DateTime("2025-04-$i"));
        }

        $crawler = $this->categorize();

        $this->assertSame('22', $crawler->filter('.summary dd')->eq(2)->text());
        $unmatched = $crawler->filter('.unmatched');
        $this->assertCount(20, $unmatched->filter('tr.transaction'));
        $this->assertStringContainsString('Shop 22', $unmatched->filter('tr.transaction')->first()->text());
        $this->assertStringContainsString('and 2 more', $unmatched->filter('.section-note')->text());

        $crawler = $this->client->click($unmatched->filter('.section-note a')->link());

        $this->assertSame('22', $crawler->filter('#transaction-count')->text());
    }

    public function testRulesInConflictAreListedAndTheTransactionStaysUncategorized(): void
    {
        $rentRule = $this->createRule('biocoop', $this->rent);
        $transaction = $this->createTransaction('CB BIOCOOP RENNES');

        $crawler = $this->categorize();

        $error = $crawler->filter('.rule-conflicts');
        $this->assertCount(1, $error->filter('tr.transaction'));
        $this->assertCount(0, $crawler->filter('.unmatched'));
        $this->assertStringContainsString(
            'Several rules with the same priority match these transactions',
            $error->text()
        );

        $ruleLinks = $error->filter('.sub-category-cell a');
        $this->assertCount(2, $ruleLinks);
        $this->assertContains(
            sprintf('/sub/category/transaction/rule/%s/edit', $rentRule->getId()),
            $ruleLinks->extract(['href'])
        );

        $this->assertNull($this->getStoredSubCategoryName($transaction));
    }

    public function testAHigherPriorityRuleSettlesTheConflict(): void
    {
        $this->createRule('biocoop', $this->rent)->setPriority(5);
        $transaction = $this->createTransaction('CB BIOCOOP RENNES');

        $crawler = $this->categorize();

        $this->assertCount(0, $crawler->filter('.rule-conflicts'));
        $this->assertSame('Rent', $this->getStoredSubCategoryName($transaction));
    }
}
