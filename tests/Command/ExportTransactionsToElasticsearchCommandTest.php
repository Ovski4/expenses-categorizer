<?php

namespace App\Tests\Command;

use App\Entity\Account;
use App\Entity\Transaction;
use App\Services\ElasticsearchClientFactory;
use Doctrine\ORM\EntityManagerInterface;
use Elasticsearch\Client;
use Elasticsearch\Namespaces\IndicesNamespace;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `app:export-transactions`, run against the test database and a fake
 * Elasticsearch client.
 */
class ExportTransactionsToElasticsearchCommandTest extends KernelTestCase
{
    private EntityManagerInterface $manager;

    /**
     * Ids of the documents sent to Elasticsearch, in order.
     *
     * @var string[]
     */
    private array $indexedIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

        $indices = $this->createStub(IndicesNamespace::class);
        $indices->method('exists')->willReturn(true);
        $elasticsearch = $this->createStub(Client::class);
        $elasticsearch->method('indices')->willReturn($indices);
        $elasticsearch->method('bulk')->willReturnCallback(function (array $params) {
            $items = [];

            foreach (array_chunk($params['body'], 2) as [$action]) {
                $this->indexedIds[] = $action['index']['_id'];
                $items[] = ['index' => ['result' => 'created']];
            }

            return ['items' => $items];
        });
        $clientFactory = $this->createStub(ElasticsearchClientFactory::class);
        $clientFactory->method('create')->willReturn($elasticsearch);
        static::getContainer()->set(ElasticsearchClientFactory::class, $clientFactory);

        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function createTransaction(string $label): Transaction
    {
        $account = (new Account())->setName('Account of '.$label)->setCurrency('EUR');
        $this->manager->persist($account);

        $transaction = (new Transaction())
            ->setAccount($account)
            ->setLabel($label)
            ->setAmount(-42.1)
            ->setCreatedAt(new \DateTime('2025-04-02'));
        $this->manager->persist($transaction);
        $this->manager->flush();

        return $transaction;
    }

    private function executeCommand(): CommandTester
    {
        $application = new Application(self::$kernel);
        $tester = new CommandTester($application->find('app:export-transactions'));
        $tester->execute([]);

        return $tester;
    }

    public function testTransactionsAreExportedPrintedAndMarkedAsSynced(): void
    {
        $id = (string) $this->createTransaction('Biocoop')->getId();

        $tester = $this->executeCommand();

        $tester->assertCommandIsSuccessful();
        $this->assertSame([$id], $this->indexedIds);
        $this->assertSame(sprintf("Transaction %s exported\nAll done!\n", $id), $tester->getDisplay());

        $this->manager->clear();
        $this->assertFalse($this->manager->find(Transaction::class, $id)?->getToSyncInElasticsearch());
    }

    public function testASecondRunHasNothingLeftToExport(): void
    {
        $this->createTransaction('Biocoop');
        $this->executeCommand();
        $this->indexedIds = [];

        $tester = $this->executeCommand();

        $this->assertSame([], $this->indexedIds);
        $this->assertStringEndsWith("All done!\n", $tester->getDisplay());
    }
}
