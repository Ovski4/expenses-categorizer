<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Entity\Transaction;
use App\Services\TransactionDayLister;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The transaction list is split into days.
 */
class TransactionListTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $manager;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        $this->account = (new Account())->setName('Test account')->setCurrency('EUR');
        $this->manager->persist($this->account);
    }

    private function createTransaction(string $label, float $amount, string $date, ?Account $account = null): void
    {
        $this->manager->persist((new Transaction())
            ->setAccount($account ?? $this->account)
            ->setLabel($label)
            ->setAmount($amount)
            ->setCreatedAt(new \DateTime($date)));
    }

    private function request(string $query = ''): Crawler
    {
        $this->manager->flush();
        $crawler = $this->client->request('GET', '/transaction/'.$query);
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

    public function testTheListIsSplitIntoDaysWithTheirTotal(): void
    {
        $this->createTransaction('Last year', -5.0, '2024-12-31');
        $this->createTransaction('First', -10.5, '2025-12-03');
        $this->createTransaction('Second', -4.25, '2025-12-03');
        $this->createTransaction('Third', 1200.0, '2025-12-31 23:59:59');

        $crawler = $this->request();

        $this->assertSame(
            ['Wednesday 31 December 2025', 'Wednesday 3 December 2025', 'Tuesday 31 December 2024'],
            $this->getTexts($crawler, '.section-heading th')
        );
        $this->assertSame(['+1,200.00 €', '−14.75 €', '−5.00 €'], $this->getTexts($crawler, '.section-heading .amount'));
        $this->assertSame(['Third', 'First', 'Second', 'Last year'], $this->getTexts($crawler, '.transaction-label'));
        $this->assertSame(['4', '4'], $this->getTexts($crawler, '.summary dd'));
    }

    public function testTheListIsFilterable(): void
    {
        $this->createTransaction('Biocoop', -5.0, '2024-10-10');
        $this->createTransaction('Biocoop', -6.0, '2025-12-10');
        $this->createTransaction('Other', -7.0, '2025-12-10');

        $crawler = $this->request('?item_filter[label]=biocoop');

        $this->assertSame(['Biocoop', 'Biocoop'], $this->getTexts($crawler, '.transaction-label'));
        $this->assertSame(['−6.00 €', '−5.00 €'], $this->getTexts($crawler, '.section-heading .amount'));
        $this->assertSame('2', $crawler->filter('#transaction-count')->text());
    }

    public function testCurrenciesAreNotAddedUp(): void
    {
        $canadian = (new Account())->setName('Canadian account')->setCurrency('CAD');
        $this->manager->persist($canadian);
        $this->createTransaction('Euros', -5.0, '2025-12-10');
        $this->createTransaction('Dollars', -7.0, '2025-12-10', $canadian);

        $crawler = $this->request();

        $totals = $this->getTexts($crawler, '.section-heading .amount div');
        sort($totals);
        $this->assertSame(['−5.00 €', '−7.00 CA$'], $totals);
    }

    public function testADayIsNeverSpreadOverTwoPages(): void
    {
        for ($i = 0; $i < 30; ++$i) {
            $this->createTransaction('Tenth '.$i, -1.0, '2025-12-10');
            $this->createTransaction('Ninth '.$i, -1.0, '2025-12-09');
        }

        $crawler = $this->request();
        $this->assertCount(30, $crawler->filter('.transaction'));
        $this->assertSame(['Wednesday 10 December 2025'], $this->getTexts($crawler, '.section-heading th'));
        $this->assertSame('60', $crawler->filter('#transaction-count')->text());

        $crawler = $this->request('?page=2');
        $this->assertCount(30, $crawler->filter('.transaction'));
        $this->assertSame(['Tuesday 9 December 2025'], $this->getTexts($crawler, '.section-heading th'));

        // Categorizing with a filter on can leave fewer pages than the current one
        $this->assertCount(30, $this->request('?page=9')->filter('.transaction'));
    }

    public function testATransactionAddedWhileTheListIsLoadingIsIgnored(): void
    {
        $this->createTransaction('Tenth', -1.0, '2025-12-10');
        $this->createTransaction('Fifth', -1.0, '2025-12-05');
        $this->manager->flush();

        $dayLister = static::getContainer()->get(TransactionDayLister::class);
        $queryBuilder = $this->manager->createQueryBuilder()
            ->select('transaction', 'account')
            ->from(Transaction::class, 'transaction')
            ->leftJoin('transaction.account', 'account')
        ;
        [$days] = $dayLister->paginate($dayLister->getOverview($queryBuilder)->days, 20);

        $this->assertSame(['2025-12-10', '2025-12-05'], array_keys($days));

        $this->createTransaction('Seventh', -1.0, '2025-12-07');
        $this->manager->flush();
        $dayLister->load($queryBuilder, $days);

        $this->assertCount(1, $days['2025-12-10']->transactions);
        $this->assertCount(1, $days['2025-12-05']->transactions);
    }

    public function testAnEmptyListIsDisplayed(): void
    {
        $this->assertStringContainsString('No transactions found', $this->request()->filter('#transaction-list')->text());
    }
}
