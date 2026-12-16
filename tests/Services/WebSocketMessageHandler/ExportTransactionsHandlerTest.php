<?php

namespace App\Tests\Services\WebSocketMessageHandler;

use App\Entity\Account;
use App\Entity\Transaction;
use App\Event\TransactionExportedEvent;
use App\Event\TransactionsExportedEvent;
use App\Event\TransactionsExportingEvent;
use App\Services\Exporter\ElasticsearchExporter;
use App\Services\WebSocketMessageHandler\ExportTransactionsHandler;
use Doctrine\ORM\EntityManagerInterface;
use Elasticsearch\Common\Exceptions\NoNodesAvailableException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ratchet\ConnectionInterface;
use React\EventLoop\LoopInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Translation\IdentityTranslator;

class ExportTransactionsHandlerTest extends TestCase
{
    private ElasticsearchExporter&MockObject $exporter;

    private EntityManagerInterface&MockObject $entityManager;

    private EventDispatcher $dispatcher;

    private ExportTransactionsHandler $handler;

    private LoopInterface $loop;

    /**
     * What the connected browser received, in order.
     *
     * @var array<int, array{topic: string, data: mixed}>
     */
    private array $received = [];

    protected function setUp(): void
    {
        $this->exporter = $this->createMock(ElasticsearchExporter::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->dispatcher = new EventDispatcher();
        $this->loop = $this->createStub(LoopInterface::class);

        $this->handler = new ExportTransactionsHandler(
            $this->exporter,
            // Returns the text it is given: enough to check which message is sent.
            new IdentityTranslator(),
            $this->entityManager,
            $this->dispatcher,
        );
    }

    /**
     * A browser connected to the web socket asks for an export.
     */
    private function handleExportRequest(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('send')->willReturnCallback(function (string $json) use ($connection) {
            $this->received[] = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

            return $connection;
        });

        $this->handler->handle($connection, $this->loop);
    }

    private function createTransaction(): Transaction
    {
        return (new Transaction())
            ->setAccount((new Account())->setName('Fake account')->setCurrency('EUR'))
            ->setLabel('Biocoop')
            ->setAmount(-42.1)
            ->setCreatedAt(new \DateTime('2025-04-02'));
    }

    public function testHandlingAMessageStartsTheAsyncExportWithItsListeners(): void
    {
        $this->exporter
            ->expects($this->once())
            ->method('exportAllAsync')
            ->with($this->loop, $this->callback(function (array $listeners): bool {
                // The exporter removes these once done, so it needs all of them.
                $this->assertSame([
                    TransactionExportedEvent::NAME,
                    TransactionsExportingEvent::NAME,
                    TransactionsExportedEvent::NAME,
                ], array_keys($listeners));

                foreach ($listeners as $eventName => $listener) {
                    $this->assertContains($listener, $this->dispatcher->getListeners($eventName));
                }

                return true;
            }));

        $this->handleExportRequest();

        $this->assertSame([], $this->received);
    }

    public function testTheNumberOfTransactionsToExportIsSentToTheClient(): void
    {
        $this->handleExportRequest();

        $this->dispatcher->dispatch(new TransactionsExportingEvent(12), TransactionsExportingEvent::NAME);

        $this->assertSame([['topic' => 'transactions.exporting', 'data' => 12]], $this->received);
    }

    public function testAnExportedTransactionIsMarkedAsSyncedAndSentToTheClient(): void
    {
        $this->handleExportRequest();
        $transaction = $this->createTransaction();
        $this->entityManager->expects($this->once())->method('persist')->with($transaction);
        // Saved once at the very end, not after each transaction.
        $this->entityManager->expects($this->never())->method('flush');

        $this->dispatcher->dispatch(
            new TransactionExportedEvent($transaction, ['result' => 'created']),
            TransactionExportedEvent::NAME
        );

        $this->assertFalse($transaction->getToSyncInElasticsearch());
        $this->assertSame(
            [['topic' => 'single_transaction.exported', 'data' => ['result' => 'created']]],
            $this->received
        );
    }

    public function testTheEndOfTheExportSavesTheSyncFlagsAndIsSentToTheClient(): void
    {
        $this->handleExportRequest();
        $this->entityManager->expects($this->once())->method('flush');

        $this->dispatcher->dispatch(new TransactionsExportedEvent(), TransactionsExportedEvent::NAME);

        $this->assertSame([['topic' => 'transactions.exported', 'data' => null]], $this->received);
    }

    public function testElasticsearchBeingDownIsSentAsAnError(): void
    {
        $this->exporter
            ->method('exportAllAsync')
            ->willThrowException(new NoNodesAvailableException('No alive nodes found in your cluster'));

        $this->handleExportRequest();

        $this->assertSame([['topic' => 'error', 'data' => 'Elasticsearch seems to be down']], $this->received);
    }
}
