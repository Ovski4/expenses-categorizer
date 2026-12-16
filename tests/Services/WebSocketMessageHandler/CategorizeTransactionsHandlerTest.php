<?php

namespace App\Tests\Services\WebSocketMessageHandler;

use App\Entity\Account;
use App\Entity\SubCategory;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\TopCategory;
use App\Entity\Transaction;
use App\Entity\TransactionType;
use App\Event\TransactionCategorizedEvent;
use App\Event\TransactionCategoryChangedEvent;
use App\Event\TransactionMatchesMultipleRulesEvent;
use App\Event\TransactionsCategorizedEvent;
use App\Services\TransactionCategorizer;
use App\Services\WebSocketMessageHandler\CategorizeTransactionsHandler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ratchet\ConnectionInterface;
use React\EventLoop\LoopInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

class CategorizeTransactionsHandlerTest extends TestCase
{
    private TransactionCategorizer&MockObject $categorizer;

    private CategorizeTransactionsHandler $handler;

    private EventDispatcher $dispatcher;

    private LoopInterface $loop;

    private SubCategory $groceries;

    private SubCategory $rent;

    protected function setUp(): void
    {
        $this->categorizer = $this->createMock(TransactionCategorizer::class);
        $this->handler = new CategorizeTransactionsHandler($this->categorizer);
        $this->loop = $this->createStub(LoopInterface::class);

        // Events go through a real dispatcher, so the test also proves that
        // getSubscribedEvents() points each event to the right method.
        $this->dispatcher = new EventDispatcher();
        $this->dispatcher->addSubscriber($this->handler);

        $everyday = (new TopCategory())
            ->setName('Everyday')
            ->setTransactionType(TransactionType::EXPENSES);
        $this->groceries = (new SubCategory())->setName('Groceries')->setTopCategory($everyday);
        $this->rent = (new SubCategory())->setName('Rent')->setTopCategory($everyday);
    }

    private function createTransaction(?SubCategory $subCategory = null): Transaction
    {
        return (new Transaction())
            ->setAccount((new Account())->setName('Fake account')->setCurrency('EUR'))
            ->setLabel('Biocoop')
            ->setAmount(-42.1)
            ->setCreatedAt(new \DateTime('2025-04-02'))
            ->setSubCategory($subCategory);
    }

    /**
     * A browser connected to the web socket, which records what it receives.
     *
     * @param array<int, array{topic: string, data: mixed}> $received
     */
    private function connectClient(array &$received): ConnectionInterface
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('send')->willReturnCallback(
            function (string $json) use (&$received, $connection) {
                $received[] = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

                return $connection;
            }
        );

        $this->handler->handle($connection, $this->loop);

        return $connection;
    }

    public function testHandlingAMessageStartsTheAsyncCategorization(): void
    {
        $this->categorizer->expects($this->once())->method('categorizeAllAsync')->with($this->loop);

        $received = [];
        $this->connectClient($received);

        $this->assertSame([], $received);
    }

    public function testACategorizedTransactionIsSentToTheClient(): void
    {
        $received = [];
        $this->connectClient($received);
        $transaction = $this->createTransaction($this->groceries);

        $this->dispatcher->dispatch(new TransactionCategorizedEvent($transaction), TransactionCategorizedEvent::NAME);

        $this->assertCount(1, $received);
        $this->assertSame('single_transaction.categorized', $received[0]['topic']);
        $this->assertSame('Biocoop', $received[0]['data']['label']);
        $this->assertSame('Groceries', $received[0]['data']['sub_category']);
        $this->assertSame('Everyday', $received[0]['data']['top_category']);
    }

    public function testAChangedCategoryIsSentWithTheOldSubCategoryName(): void
    {
        $received = [];
        $this->connectClient($received);
        $transaction = $this->createTransaction($this->groceries);

        $this->dispatcher->dispatch(
            new TransactionCategoryChangedEvent($transaction, $this->rent),
            TransactionCategoryChangedEvent::NAME
        );

        $this->assertCount(1, $received);
        $this->assertSame('single_transaction.category_changed', $received[0]['topic']);
        $this->assertSame('Rent', $received[0]['data']['old_sub_category']);
        $this->assertSame('Groceries', $received[0]['data']['transaction']['sub_category']);
    }

    public function testRulesInConflictAreSentWithTheTransaction(): void
    {
        $received = [];
        $this->connectClient($received);
        $transaction = $this->createTransaction();
        $rules = [
            (new SubCategoryTransactionRule())->setContains('biocoop')->setSubCategory($this->groceries),
            (new SubCategoryTransactionRule())->setContains('bio')->setSubCategory($this->rent),
        ];

        $this->dispatcher->dispatch(
            new TransactionMatchesMultipleRulesEvent($transaction, $rules),
            TransactionMatchesMultipleRulesEvent::NAME
        );

        $this->assertCount(1, $received);
        $this->assertSame('single_transaction.matches_multiple_rules', $received[0]['topic']);
        $this->assertSame('Biocoop', $received[0]['data']['transaction']['label']);
        $this->assertSame(
            ['Groceries', 'Rent'],
            array_column($received[0]['data']['rules'], 'sub_category')
        );
        $this->assertSame(['biocoop', 'bio'], array_column($received[0]['data']['rules'], 'contains'));
    }

    public function testTheEndOfTheCategorizationIsSentWithoutData(): void
    {
        $received = [];
        $this->connectClient($received);

        $this->dispatcher->dispatch(new TransactionsCategorizedEvent(), TransactionsCategorizedEvent::NAME);

        $this->assertSame([['topic' => 'transactions.categorized', 'data' => null]], $received);
    }

    public function testEveryConnectedClientGetsTheMessageUntilItDisconnects(): void
    {
        $receivedByFirst = [];
        $receivedBySecond = [];
        $first = $this->connectClient($receivedByFirst);
        $this->connectClient($receivedBySecond);

        $this->dispatcher->dispatch(new TransactionsCategorizedEvent(), TransactionsCategorizedEvent::NAME);
        $this->handler->detachClients($first);
        $this->dispatcher->dispatch(new TransactionsCategorizedEvent(), TransactionsCategorizedEvent::NAME);

        $this->assertCount(1, $receivedByFirst);
        $this->assertCount(2, $receivedBySecond);
    }

    public function testDetachingAnUnknownClientIsHarmless(): void
    {
        $received = [];
        $this->connectClient($received);

        $this->handler->detachClients($this->createStub(ConnectionInterface::class));
        $this->dispatcher->dispatch(new TransactionsCategorizedEvent(), TransactionsCategorizedEvent::NAME);

        $this->assertCount(1, $received);
    }
}
