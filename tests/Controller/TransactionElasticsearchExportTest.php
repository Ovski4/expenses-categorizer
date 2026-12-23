<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Entity\Transaction;
use App\Services\ElasticsearchClientFactory;
use Doctrine\ORM\EntityManagerInterface;
use Elasticsearch\Client;
use Elasticsearch\Common\Exceptions\NoNodesAvailableException;
use Elasticsearch\Namespaces\IndicesNamespace;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The "export transactions to elasticsearch" page, submitted without the web
 * socket (the fallback the page uses when the socket cannot be opened).
 * Elasticsearch itself is replaced by a fake client.
 */
class TransactionElasticsearchExportTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $manager;

    private Account $account;

    private IndicesNamespace&MockObject $indices;

    /**
     * Labels of the transactions sent to Elasticsearch, in order.
     *
     * @var string[]
     */
    private array $indexedLabels = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();

        $this->indices = $this->createMock(IndicesNamespace::class);
        $elasticsearch = $this->createMock(Client::class);
        $elasticsearch->method('indices')->willReturn($this->indices);
        $elasticsearch->method('bulk')->willReturnCallback(function (array $params) {
            $items = [];

            foreach (array_chunk($params['body'], 2) as [, $document]) {
                $this->indexedLabels[] = $document['label'];

                // Elasticsearch answers "updated" for a document it already holds.
                $items[] = ['index' => ['result' => str_contains($document['label'], 'again') ? 'updated' : 'created']];
            }

            return ['items' => $items];
        });
        $clientFactory = $this->createStub(ElasticsearchClientFactory::class);
        $clientFactory->method('create')->willReturn($elasticsearch);
        static::getContainer()->set(ElasticsearchClientFactory::class, $clientFactory);

        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        $this->account = (new Account())->setName('Test account')->setCurrency('EUR');
        $this->manager->persist($this->account);
    }

    private function createTransaction(string $label, bool $toSync = true): Transaction
    {
        $transaction = (new Transaction())
            ->setAccount($this->account)
            ->setLabel($label)
            ->setAmount(-42.1)
            ->setCreatedAt(new \DateTime('2025-04-02'));

        $this->manager->persist($transaction);
        $this->manager->flush();

        if (!$toSync) {
            // A new transaction is always flagged "to sync": the flag can only
            // be dropped by a later update.
            $transaction->setToSyncInElasticsearch(false);
            $this->manager->flush();
        }

        return $transaction;
    }

    private function export(): Crawler
    {
        $crawler = $this->client->request('PATCH', '/transaction/export/elasticsearch');
        $this->assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * The "to sync" flag as stored in the database, not as left in memory.
     */
    private function isStoredAsToSync(Transaction $transaction): bool
    {
        $this->manager->clear();
        $stored = $this->manager->find(Transaction::class, $transaction->getId());
        $this->assertNotNull($stored);

        return (bool) $stored->getToSyncInElasticsearch();
    }

    public function testCreatedAndUpdatedTransactionsAreCounted(): void
    {
        $this->indices->method('exists')->willReturn(true);
        $biocoop = $this->createTransaction('Biocoop');
        $payslip = $this->createTransaction('Payslip');
        $edited = $this->createTransaction('Rent, exported again');

        $crawler = $this->export();

        // Total, synced, created, updated
        $this->assertSame(['3', '3', '2', '1'], $crawler->filter('table tbody td')->extract(['_text']));
        $this->assertCount(0, $crawler->filter('.alert-danger'));
        $this->assertFalse($this->isStoredAsToSync($biocoop));
        $this->assertFalse($this->isStoredAsToSync($payslip));
        $this->assertFalse($this->isStoredAsToSync($edited));
    }

    public function testAlreadySyncedTransactionsAreNotSentAgain(): void
    {
        $this->indices->method('exists')->willReturn(true);
        $this->createTransaction('Already synced', false);
        $this->createTransaction('Biocoop');

        $crawler = $this->export();

        $this->assertSame(['Biocoop'], $this->indexedLabels);
        $this->assertSame(['1', '1', '1', '0'], $crawler->filter('table tbody td')->extract(['_text']));
    }

    public function testWithNothingToSyncTheCountsAreZero(): void
    {
        $this->indices->method('exists')->willReturn(true);

        $crawler = $this->export();

        $this->assertSame([], $this->indexedLabels);
        $this->assertSame(['0', '0', '0', '0'], $crawler->filter('table tbody td')->extract(['_text']));
    }

    public function testElasticsearchBeingDownIsReportedAndNothingIsMarkedAsSynced(): void
    {
        $this->indices
            ->method('exists')
            ->willThrowException(new NoNodesAvailableException('No alive nodes found in your cluster'));
        $transaction = $this->createTransaction('Biocoop');

        $crawler = $this->export();

        $this->assertSame('Elasticsearch seems to be down', $crawler->filter('.alert-danger')->text());
        $this->assertCount(0, $crawler->filter('table tbody td'));
        $this->assertTrue($this->isStoredAsToSync($transaction));
    }
}
