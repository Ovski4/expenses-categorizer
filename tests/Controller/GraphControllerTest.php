<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Entity\AccountType;
use App\Entity\SubCategory;
use App\Entity\TopCategory;
use App\Entity\Transaction;
use App\Entity\TransactionType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

class GraphControllerTest extends WebTestCase
{
    private const PAGES = ['/graph/month', '/graph/year', '/graph/categories', '/graph/budget', '/graph/assets'];

    private KernelBrowser $client;

    private EntityManagerInterface $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function createAccount(string $name, string $currency = 'EUR', AccountType $type = AccountType::Checking, float $startingBalance = 0.0): Account
    {
        $account = (new Account())->setName($name)->setCurrency($currency)->setType($type)->setStartingBalance($startingBalance);
        $this->manager->persist($account);

        return $account;
    }

    private function createSubCategory(string $topCategoryName, string $name, string $type = TransactionType::EXPENSES): SubCategory
    {
        $topCategory = (new TopCategory())->setName($topCategoryName)->setTransactionType($type);
        $subCategory = (new SubCategory())->setName($name)->setTopCategory($topCategory);
        $this->manager->persist($topCategory);
        $this->manager->persist($subCategory);

        return $subCategory;
    }

    private function createTransaction(Account $account, float $amount, string $date, ?SubCategory $subCategory = null): void
    {
        $this->manager->persist((new Transaction())
            ->setAccount($account)
            ->setLabel("Transaction of $amount")
            ->setAmount($amount)
            ->setCreatedAt(new \DateTime($date))
            ->setSubCategory($subCategory));
    }

    private function request(string $url): Crawler
    {
        $this->manager->flush();
        $crawler = $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @return string[]
     */
    private function getTexts(Crawler $crawler, string $selector): array
    {
        // Amounts hold non breaking spaces
        return $crawler->filter($selector)->each(fn (Crawler $node) => str_replace("\u{a0}", ' ', $node->text()));
    }

    /**
     * @return array<string, mixed>
     */
    private function getGraph(Crawler $crawler, int $position = 0): array
    {
        return json_decode((string) $crawler->filter('[data-graph]')->eq($position)->attr('data-graph'), true);
    }

    public function testPagesWorkWithoutAnyAccount(): void
    {
        foreach (self::PAGES as $page) {
            $this->assertStringContainsString('No transactions found', $this->request($page)->filter('#main')->text());
        }
    }

    public function testMonthComparesSpendingWithThePreviousMonths(): void
    {
        $account = $this->createAccount('Main');
        $food = $this->createSubCategory('Food', 'Groceries');
        $salary = $this->createSubCategory('Work', 'Salary', TransactionType::REVENUES);
        $this->createTransaction($account, -100.0, '2025-01-10', $food);
        $this->createTransaction($account, -200.0, '2025-02-10', $food);
        $this->createTransaction($account, -180.0, '2025-03-05', $food);
        $this->createTransaction($account, -20.0, '2025-03-31');
        $this->createTransaction($account, 1000.0, '2025-03-01', $salary);

        $crawler = $this->request('/graph/month');

        $this->assertSame('March 2025', $crawler->filter('.period strong')->text());
        $this->assertSame(
            ['200.00 €', '50.00 € more than usual', '1,000.00 €', '0.00 € on average', '+800.00 €', 'Received minus spent'],
            $this->getTexts($crawler, '.summary dd')
        );

        [$march, $average] = $this->getGraph($crawler)['datasets'];
        $this->assertSame('Average of 2 months', $average['label']);
        $this->assertEquals([0, 0, 0, 0, 180], array_slice($march['data'], 0, 5));
        $this->assertEquals(200, $march['data'][30]);
        $this->assertEquals([0, 150], array_slice($average['data'], 8, 2));

        $categories = $this->getGraph($crawler, 1);
        $this->assertSame(['Food', 'To categorize'], $categories['labels']);
        $this->assertEquals([180, 20], $categories['datasets'][0]['data']);
        $this->assertEquals([150, 0], $categories['datasets'][1]['data']);

        $this->assertSame(['Transaction of -180', 'Transaction of -20'], $this->getTexts($crawler, '.expenses a'));
        $this->assertSame(['Food › Groceries, Wed 5 Mar', 'To categorize, Mon 31 Mar'], $this->getTexts($crawler, '.expenses small'));
    }

    public function testShortMonthsAreComparedWithWholeMonths(): void
    {
        $account = $this->createAccount('Main');
        $this->createTransaction($account, -1000.0, '2025-01-31');
        $this->createTransaction($account, -1000.0, '2025-02-28');

        $crawler = $this->request('/graph/month');

        $this->assertSame('0.00 € less than usual', $this->getTexts($crawler, '.summary dd')[1]);
        $this->assertEquals([0, 1000], array_slice($this->getGraph($crawler)['datasets'][1]['data'], 26));
    }

    public function testUnusedMonthsDoNotLowerTheAverages(): void
    {
        $account = $this->createAccount('Main');
        $this->createTransaction($account, -100.0, '2025-01-10');
        $this->createTransaction($account, -300.0, '2025-06-10');
        $this->createTransaction($account, -200.0, '2025-07-10');

        $crawler = $this->request('/graph/month');

        $this->assertSame('0.00 € less than usual', $this->getTexts($crawler, '.summary dd')[1]);
        $this->assertSame('Average of 2 months', $this->getGraph($crawler)['datasets'][1]['label']);
        $this->assertEquals([200], $this->getGraph($crawler, 1)['datasets'][1]['data']);
    }

    public function testTheFirstMonthHasNothingToBeComparedWith(): void
    {
        $this->createTransaction($this->createAccount('Main'), -100.0, '2025-01-10');

        $crawler = $this->request('/graph/month');

        $this->assertCount(1, $this->getGraph($crawler)['datasets']);
        $this->assertCount(1, $this->getGraph($crawler, 1)['datasets']);
        $this->assertStringNotContainsString('usual', $crawler->filter('.summary')->text());
        $this->assertCount(0, $crawler->filter('.period a'));
    }

    public function testMonthsWithoutTransactionsAreClamped(): void
    {
        $account = $this->createAccount('Main');
        $this->createTransaction($account, -1.0, '2025-01-10');
        $this->createTransaction($account, -1.0, '2025-03-10');

        foreach (['1999-01' => 'January 2025', '2025-02' => 'February 2025', '2099-01' => 'March 2025', 'nope' => 'March 2025'] as $month => $title) {
            $this->assertSame($title, $this->request('/graph/month?month='.$month)->filter('.period strong')->text());
        }
    }

    public function testExcludedCategoriesAreLeftOut(): void
    {
        $sent = $this->createSubCategory('Transfer', 'To savings');
        $sent->getTopCategory()->setExcludedFromGraphs(true);
        $received = $this->createSubCategory('Transfer', 'From savings', TransactionType::REVENUES);
        $received->getTopCategory()->setExcludedFromGraphs(true);
        $account = $this->createAccount('Main');
        $this->createTransaction($account, -10.0, '2025-03-05');
        $this->createTransaction($account, -500.0, '2025-03-05', $sent);
        $this->createTransaction($account, 700.0, '2025-03-05', $received);

        $crawler = $this->request('/graph/month');

        $this->assertSame('10.00 €', $this->getTexts($crawler, '.summary dd')[0]);
        $this->assertSame('−10.00 €', $this->getTexts($crawler, '.summary dd')[2]);
        $this->assertCount(1, $crawler->filter('.expenses li'));
    }

    public function testYearStartsWithTheFirstTransaction(): void
    {
        $account = $this->createAccount('Main');
        $this->createTransaction($account, -300.0, '2024-07-14', $this->createSubCategory('Food', 'Groceries'));
        $this->createTransaction($account, 200.0, '2024-12-31');
        $this->createTransaction($account, -1.0, '2025-01-01');

        $crawler = $this->request('/graph/year?year=2024');

        $this->assertSame(['Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], $this->getGraph($crawler)['labels']);
        $this->assertSame(['Spent', 'Received', 'Overspent'], $this->getTexts($crawler, '.summary dt'));
        $this->assertSame(
            ['300.00 €', '150.00 € a month', '200.00 €', '100.00 € a month', '100.00 €', '50 % more than what came in'],
            $this->getTexts($crawler, '.summary dd')
        );
        $this->assertSame(['300', '-', '-', '-', '-', '-', '300 €'], $this->getTexts($crawler, '.spending-table tbody td'));
    }

    public function testYearShowsWhatWasSaved(): void
    {
        $account = $this->createAccount('Main');
        $this->createTransaction($account, -250.0, '2024-07-14');
        $this->createTransaction($account, 1000.0, '2024-07-15');

        $crawler = $this->request('/graph/year');

        $this->assertSame('Saved', $crawler->filter('.summary dt')->last()->text());
        $this->assertSame(['750.00 €', '75 % of what came in'], array_slice($this->getTexts($crawler, '.summary dd'), -2));
    }

    public function testAPeriodWithoutExpenses(): void
    {
        $this->createTransaction($this->createAccount('Main'), 1000.0, '2025-01-10');

        $this->assertSame(['No expenses in this period'], $this->getTexts($this->request('/graph/month'), '.expenses li'));
        $this->assertSame(['No expenses in this period'], $this->getTexts($this->request('/graph/categories'), '#graphs p'));
        $this->assertSame(['No expenses in this period'], $this->getTexts($this->request('/graph/budget'), '#graphs p'));
    }

    public function testCategoriesAreSplitIntoSubCategories(): void
    {
        $account = $this->createAccount('Main');
        $groceries = $this->createSubCategory('Food', 'Groceries');
        $this->createTransaction($account, -90.0, '2025-01-10', $groceries);
        foreach (['Restaurant' => -50.0, 'Bakery' => -40.0, 'Market' => -30.0, 'Coffee' => -20.0] as $name => $amount) {
            $subCategory = (new SubCategory())->setName($name)->setTopCategory($groceries->getTopCategory());
            $this->manager->persist($subCategory);
            $this->createTransaction($account, $amount, '2025-02-10', $subCategory);
        }
        $this->createTransaction($account, -10.0, '2025-02-10', $this->createSubCategory('Leisure', 'Cinema'));
        $this->createTransaction($account, -5.0, '2025-02-10');

        $crawler = $this->request('/graph/categories');

        $this->assertSame('Food', $crawler->filter('h2')->first()->text());
        $this->assertSame(['Groceries', 'Restaurant', 'Bakery', 'Others'], array_column($this->getGraph($crawler)['datasets'], 'label'));
        $this->assertEquals([0, 50], array_values($this->getGraph($crawler)['datasets'][3]['data']));
        $this->assertSame(['Food', 'Leisure', 'To categorize'], $this->getTexts($crawler, '.category-card strong'));

        $crawler = $this->client->click($crawler->filter('.category-card')->eq(1)->link());

        $this->assertSame('Leisure', $crawler->filter('h2')->first()->text());
        $this->assertSame(['Cinema'], array_column($this->getGraph($crawler)['datasets'], 'label'));

        $crawler = $this->client->click($crawler->filter('.category-card')->last()->link());

        $this->assertSame('To categorize', $crawler->filter('h2')->first()->text());
    }

    public function testTheBudgetCrossesFixedAndEssential(): void
    {
        $account = $this->createAccount('Main');
        $rent = $this->createSubCategory('Home', 'Rent')->setFixed(true)->setEssential(true);
        $streaming = $this->createSubCategory('Culture', 'Streaming')->setFixed(true);
        $groceries = $this->createSubCategory('Food', 'Groceries')->setEssential(true);
        $cinema = $this->createSubCategory('Leisure', 'Cinema');
        $salary = $this->createSubCategory('Work', 'Salary', TransactionType::REVENUES);
        $transfer = $this->createSubCategory('Transfer', 'To savings');
        $transfer->getTopCategory()->setExcludedFromGraphs(true);
        foreach (['2025-01-05', '2025-02-05'] as $date) {
            $this->createTransaction($account, -500.0, $date, $rent);
            $this->createTransaction($account, 2000.0, $date, $salary);
        }
        $this->createTransaction($account, -20.0, '2025-01-10', $streaming);
        $this->createTransaction($account, -300.0, '2025-01-10', $groceries);
        $this->createTransaction($account, -80.0, '2025-02-10', $cinema);
        $this->createTransaction($account, -40.0, '2025-02-10');
        $this->createTransaction($account, -900.0, '2025-02-10', $transfer);

        $crawler = $this->request('/graph/budget');

        $this->assertSame('Jan 2025 - Feb 2025', $crawler->filter('.period strong')->text());
        $this->assertSame([
            '500 €To renegotiate', '10 €To cancel', '510 €26 % of revenues',
            '150 €To keep an eye on', '40 €To reduce', '190 €10 % of revenues',
            '650 €33 % of revenues', '50 €3 % of revenues', '700 €35 % of revenues',
        ], $this->getTexts($crawler, '.budget-table tbody td, .budget-table tfoot td'));
        $this->assertStringContainsString('Averages over 2 months, without the current one. Without 20 € a month to categorize.', $this->getTexts($crawler, '.graph-detail')[0]);
    }

    public function testTheBudgetCoversTwelveWholeMonths(): void
    {
        $account = $this->createAccount('Main');
        $rent = $this->createSubCategory('Home', 'Rent')->setFixed(true)->setEssential(true);
        foreach (range(0, 13) as $monthsAgo) {
            $this->createTransaction($account, 0 === $monthsAgo ? -9000.0 : -100.0 * $monthsAgo, "first day of -$monthsAgo months", $rent);
        }

        $crawler = $this->request('/graph/budget');

        // From 1 to 12 months ago
        $this->assertSame('650 €To renegotiate', $this->getTexts($crawler, '.budget-table tbody td')[0]);
        $this->assertCount(1, $crawler->filter('.period a'));

        $crawler = $this->client->click($crawler->filter('.period a')->link());

        $this->assertSame('1,300 €To renegotiate', $this->getTexts($crawler, '.budget-table tbody td')[0]);
        $this->assertStringContainsString('Over one month.', $crawler->filter('.graph-detail')->text());
    }

    public function testTheBudgetShowsTheCurrentMonthWhenThereIsNoOther(): void
    {
        $this->createTransaction($this->createAccount('Main'), -50.0, 'first day of this month', $this->createSubCategory('Leisure', 'Cinema'));

        $this->assertSame('50 €To reduce', $this->getTexts($this->request('/graph/budget'), '.budget-table tbody td')[4]);
    }

    public function testAssetsKeepCurrenciesApart(): void
    {
        $lastYear = (int) date('Y') - 1;
        $checking = $this->createAccount('Checking', startingBalance: 1000.0);
        $savings = $this->createAccount('Savings', type: AccountType::Savings);
        $dollars = $this->createAccount('Dollars', 'CAD', AccountType::Investment);
        $this->createTransaction($checking, -100.0, "$lastYear-06-10");
        $this->createTransaction($checking, -50.0, date('Y-01-01'));
        $this->createTransaction($savings, 500.0, date('Y-01-01'));
        $this->createTransaction($dollars, 70.0, "$lastYear-06-10");

        $crawler = $this->request('/graph/assets?currency=EUR');

        $this->assertSame(
            ['1,350.00 €', '+450.00 € since January', '70.00 CA$', '0.00 CA$ since January'],
            $this->getTexts($crawler, '.summary dd')
        );
        $this->assertSame(['Checking', 'Savings', 'Dollars'], $this->getTexts($crawler, '.item-title'));
        $this->assertSame(['−50.00 €', '+500.00 €', '0.00 CA$'], $this->getTexts($crawler, '.account-change'));

        $datasets = $this->getGraph($crawler)['datasets'];
        $this->assertSame(['Checking and credit', 'Savings'], array_column($datasets, 'label'));
        $this->assertEquals([850, 500], array_map(fn (array $dataset) => $dataset['data'][date('Y-m')], array_values($datasets)));
    }

    public function testClosedAccountsAreNotListedInTheAssets(): void
    {
        $this->createTransaction($this->createAccount('Open'), 10.0, '2020-01-10');

        $closed = $this->createAccount('Closed')->setClosedAt(new \DateTimeImmutable('2020-01-12'));
        $this->createTransaction($closed, 0.3, '2020-01-10');
        $this->createTransaction($closed, -0.1, '2020-01-11');
        $this->createTransaction($closed, -0.2, '2020-01-12');

        $crawler = $this->request('/graph/assets');

        $this->assertSame(['Open'], $this->getTexts($crawler, '.item-title'));
    }

    public function testAnEmptyAccountIsOpenUntilItsClosingDate(): void
    {
        $unused = $this->createAccount('Unused for years');
        $this->createTransaction($unused, -30.0, '2020-01-10');
        $this->createTransaction($unused, 30.0, '2020-01-11');
        $this->createAccount('Never used');
        $this->createAccount('Starting balance only', startingBalance: 10.0);

        $this->assertSame(['Starting balance only', 'Unused for years'], $this->getTexts($this->request('/graph/assets'), '.item-title'));
    }

    public function testClosedAccountsStillCountInThePast(): void
    {
        $open = $this->createAccount('Open');
        $this->createTransaction($open, 1000.0, '-20 months');
        $this->createTransaction($open, -5.0, 'first day of -5 months');
        $closed = $this->createAccount('Closed')->setClosedAt(new \DateTimeImmutable('first day of -5 months'));
        $this->createTransaction($closed, 300.0, 'first day of -6 months');
        $this->createTransaction($closed, -300.0, 'first day of -5 months');
        $getMonth = fn (string $date) => (new \DateTimeImmutable($date))->format('Y-m');

        $crawler = $this->request('/graph/assets');
        $history = $this->getGraph($crawler)['datasets']['Checking and credit']['data'];
        $this->assertEquals(1300, $history[$getMonth('first day of -6 months')]);
        $this->assertEquals(995, $history[$getMonth('first day of -5 months')]);

        $url = '/graph/month?month='.$getMonth('first day of -5 months');
        $this->assertSame('305.00 €', $this->getTexts($this->request($url), '.summary dd')[0]);
    }

    public function testClosedAccountsDoNotCountWhenSomeAccountsArePicked(): void
    {
        $picked = $this->createAccount('Picked');
        $other = $this->createAccount('Other');
        $closed = $this->createAccount('Closed')->setClosedAt(new \DateTimeImmutable('2020-01-11'));
        $this->createTransaction($picked, -10.0, '2020-01-10');
        $this->createTransaction($other, -20.0, '2020-01-10');
        $this->createTransaction($closed, -40.0, '2020-01-10');
        $this->createTransaction($closed, 40.0, '2020-01-11');

        $this->assertSame('70.00 €', $this->getTexts($this->request('/graph/month'), '.summary dd')[0]);
        $this->assertSame('10.00 €', $this->getTexts($this->request('/graph/month?accounts[]='.$picked->getId()), '.summary dd')[0]);
    }

    public function testAnAccountLeftOutStaysOutOnceClosed(): void
    {
        $picked = $this->createAccount('Picked');
        $closed = $this->createAccount('Closed')->setClosedAt(new \DateTimeImmutable('2020-01-11'));
        $this->createTransaction($picked, -10.0, '2020-01-10');
        $this->createTransaction($closed, -40.0, '2020-01-10');
        $this->createTransaction($closed, 40.0, '2020-01-11');

        $crawler = $this->request('/graph/month?accounts[]='.$picked->getId());

        $this->assertSame('10.00 €', $this->getTexts($crawler, '.summary dd')[0]);
        $this->assertStringNotContainsString('All accounts', $crawler->filter('.account-picker summary')->text());
    }

    /**
     * @return string[]
     */
    private function getAccountsToPick(string $url): array
    {
        return $this->request($url)->filter('.accounts input')->each(fn (Crawler $node) => $node->nextAll()->getNode(0)->firstChild->textContent);
    }

    public function testEveryAccountCanBePickedWhateverThePeriod(): void
    {
        $this->createTransaction($this->createAccount('Always'), -10.0, '2023-01-10');
        $old = $this->createAccount('Old')->setClosedAt(new \DateTimeImmutable('2024-03-15'));
        $this->createTransaction($old, -20.0, '2023-01-10');
        $new = $this->createAccount('New')->setOpenedAt(new \DateTimeImmutable('2024-04-15'));
        $this->createTransaction($new, -40.0, '2025-12-10');

        foreach (['month?month=2023-01', 'month?month=2025-12', 'year?year=2023', 'categories?month=2025-12', 'assets'] as $page) {
            $this->assertSame(['Always', 'New', 'Old'], $this->getAccountsToPick('/graph/'.$page));
        }
    }

    public function testTheDatesOfTheAccountsAreShown(): void
    {
        $opened = new \DateTimeImmutable('2019-02-03');
        $closed = new \DateTimeImmutable('2024-03-15');
        $this->createTransaction($this->createAccount('A'), -10.0, '2023-01-10');
        $this->createAccount('B')->setOpenedAt($opened);
        $this->createAccount('C')->setClosedAt($closed);
        $this->createAccount('D')->setOpenedAt($opened)->setClosedAt($closed);

        $this->assertSame(
            [
                'Checking account',
                'Checking account, since 3 Feb 2019',
                'Checking account, until 15 Mar 2024',
                'Checking account, 3 Feb 2019 - 15 Mar 2024',
            ],
            $this->getTexts($this->request('/graph/month'), '.accounts small')
        );
    }

    public function testATransactionAfterTheClosingDateCanBeLeftOut(): void
    {
        $open = $this->createAccount('Open');
        $this->createTransaction($open, -10.0, '2024-04-10');
        $closed = $this->createAccount('Closed')->setClosedAt(new \DateTimeImmutable('2024-03-15'));
        $this->createTransaction($closed, -20.0, '2024-04-02');

        $crawler = $this->request('/graph/month?month=2024-04');
        $this->assertSame('30.00 €', $this->getTexts($crawler, '.summary dd')[0]);
        $this->assertCount(2, $crawler->filter('.accounts [checked]'));

        $crawler = $this->request('/graph/month?month=2024-04&accounts[]='.$open->getId());
        $this->assertSame('10.00 €', $this->getTexts($crawler, '.summary dd')[0]);
        $this->assertCount(1, $crawler->filter('.accounts [checked]'));
    }

    public function testAssetsListAClosedAccountThatIsNotEmpty(): void
    {
        $this->createTransaction($this->createAccount('Open'), 10.0, '2020-01-10');
        $this->createTransaction($this->createAccount('Closed')->setClosedAt(new \DateTimeImmutable('2020-02-10')), 5.0, '2020-01-10');

        $crawler = $this->request('/graph/assets');

        $this->assertSame('15.00 €', $this->getTexts($crawler, '.summary dd')[0]);
        $this->assertSame(['Closed', 'Open'], $this->getTexts($crawler, '.item-title'));
    }

    public function testAssetsListAClosedAccountThatWasPicked(): void
    {
        $open = $this->createAccount('Open');
        $this->createTransaction($open, 10.0, '2020-01-10');
        $closed = $this->createAccount('Closed', 'CAD')->setClosedAt(new \DateTimeImmutable('2020-01-11'));
        $this->createTransaction($closed, -40.0, '2020-01-10');
        $this->createTransaction($closed, 40.0, '2020-01-11');

        $crawler = $this->request('/graph/assets?accounts[]='.$closed->getId());
        $this->assertSame(['Closed'], $this->getTexts($crawler, '.item-title'));
        $this->assertSame('0.00 CA$', $this->getTexts($crawler, '.summary dd')[0]);

        $crawler = $this->request("/graph/assets?accounts[]={$closed->getId()}&accounts[]={$open->getId()}");
        $this->assertEqualsCanonicalizing(['Closed', 'Open'], $this->getTexts($crawler, '.item-title'));
    }

    public function testAssetsListAClosedAccountEmptiedThisYear(): void
    {
        $lastYear = (int) date('Y') - 1;
        $closed = $this->createAccount('Closed')->setClosedAt(new \DateTimeImmutable(date('Y-01-01')));
        $this->createTransaction($closed, 500.0, "$lastYear-06-10");
        $this->createTransaction($closed, -500.0, date('Y-01-01'));
        $this->createTransaction($this->createAccount('Open'), 500.0, date('Y-01-01'));

        $crawler = $this->request('/graph/assets');

        $this->assertSame(['500.00 €', '0.00 € since January'], $this->getTexts($crawler, '.summary dd'));
        $this->assertSame(['Closed', 'Open'], $this->getTexts($crawler, '.item-title'));
        $this->assertSame(['−500.00 €', '+500.00 €'], $this->getTexts($crawler, '.account-change'));
    }

    public function testAClosedAccountCanBePickedForThePast(): void
    {
        $this->createTransaction($this->createAccount('Open'), -10.0, '2024-01-10');
        $closed = $this->createAccount('Closed')->setClosedAt(new \DateTimeImmutable('2024-02-15'));
        $this->createTransaction($closed, -20.0, '2024-01-10');
        $this->createTransaction($closed, 20.0, '2024-02-15');

        $crawler = $this->request('/graph/month?month=2024-01&accounts[]='.$closed->getId());

        $this->assertSame('20.00 €', $this->getTexts($crawler, '.summary dd')[0]);
        $this->assertSame([$closed->getId()], $crawler->filter('.accounts [checked]')->each(fn (Crawler $node) => $node->attr('value')));
    }

    public function testAssetsShowAnOpenAccountThatWasAlwaysPaidOff(): void
    {
        $creditCard = $this->createAccount('Credit card', type: AccountType::CreditCard);
        $this->createTransaction($creditCard, -30.0, 'today');
        $this->createTransaction($creditCard, 30.0, 'today');

        $this->assertSame(['Credit card'], $this->getTexts($this->request('/graph/assets'), '.item-title'));
    }

    public function testCurrencyWithOnlyClosedAccountsCanStillBeSeen(): void
    {
        $this->createTransaction($this->createAccount('Open'), -10.0, '2020-02-10');
        $closed = $this->createAccount('Closed', 'CAD')->setClosedAt(new \DateTimeImmutable('2020-01-11'));
        $this->createTransaction($closed, -40.0, '2020-01-10');
        $this->createTransaction($closed, 40.0, '2020-01-11');

        $crawler = $this->request('/graph/month?currency=CAD');
        $this->assertSame('40.00 CA$', $this->getTexts($crawler, '.summary dd')[0]);

        $this->assertSame(['Euro'], $this->getTexts($this->request('/graph/assets'), '.summary dt'));
    }

    public function testOnlyThePickedAccountsAreCounted(): void
    {
        $first = $this->createAccount('First');
        $second = $this->createAccount('Second');
        $dollars = $this->createAccount('Dollars', 'CAD');
        $savings = $this->createAccount('Savings', type: AccountType::Savings);
        $this->createTransaction($first, -10.0, '2025-03-05');
        $this->createTransaction($second, -20.0, '2025-03-05');
        $this->createTransaction($savings, -40.0, '2025-03-05');
        $this->createTransaction($dollars, -80.0, '2025-03-04');
        $getSpent = fn (string $query) => $this->getTexts($this->request('/graph/month'.$query), '.summary dd')[0];

        // The currency of the last used account
        $this->assertSame('30.00 €', $getSpent(''));
        $this->assertSame('10.00 €', $getSpent('?accounts[]='.$first->getId()));
        $this->assertSame('80.00 CA$', $getSpent('?currency=CAD&accounts[]='.$first->getId()));
        // Unknown ones are ignored
        $this->assertSame('30.00 €', $getSpent('?currency=USD&accounts[]=deleted'));

        $crawler = $this->request('/graph/month?currency=CAD&accounts[]='.$first->getId());
        $this->assertSame(
            [$dollars->getId(), $first->getId()],
            $crawler->filter('.accounts [checked]')->each(fn (Crawler $node) => $node->attr('value'))
        );
        $this->assertStringContainsString((string) $first->getId(), (string) $crawler->selectLink('Year')->attr('href'));
    }
}
