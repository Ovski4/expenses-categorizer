<?php

namespace App\Tests\Services;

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
use App\Exception\TransactionMatchesMultipleRulesException;
use App\Repository\TransactionRepository;
use App\Services\ConnectionKeeper;
use App\Services\RuleChecker;
use App\Services\TransactionCategorizer;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use React\EventLoop\StreamSelectLoop;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Contracts\EventDispatcher\Event;

class TransactionCategorizerTest extends TestCase
{
    private RuleChecker&MockObject $ruleChecker;

    private EntityManagerInterface&MockObject $entityManager;

    private TransactionRepository&MockObject $transactionRepository;

    private ConnectionKeeper&MockObject $connectionKeeper;

    private TransactionCategorizer $categorizer;

    /**
     * Every event the categorizer dispatched, in order.
     *
     * @var Event[]
     */
    private array $events = [];

    protected function setUp(): void
    {
        $this->ruleChecker = $this->createMock(RuleChecker::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->transactionRepository = $this->createMock(TransactionRepository::class);
        $this->connectionKeeper = $this->createMock(ConnectionKeeper::class);

        $dispatcher = new EventDispatcher();
        $eventNames = [
            TransactionCategorizedEvent::NAME,
            TransactionCategoryChangedEvent::NAME,
            TransactionMatchesMultipleRulesEvent::NAME,
            TransactionsCategorizedEvent::NAME,
        ];
        foreach ($eventNames as $eventName) {
            $dispatcher->addListener($eventName, function (Event $event): void {
                $this->events[] = $event;
            });
        }

        $this->categorizer = new TransactionCategorizer(
            $this->ruleChecker,
            $this->entityManager,
            $this->transactionRepository,
            $dispatcher,
            $this->connectionKeeper,
        );
    }

    private function createSubCategory(string $name): SubCategory
    {
        $topCategory = (new TopCategory())
            ->setName('Top '.$name)
            ->setTransactionType(TransactionType::EXPENSES);

        return (new SubCategory())->setName($name)->setTopCategory($topCategory);
    }

    private function createTransaction(string $label = 'Fake transaction'): Transaction
    {
        return (new Transaction())
            ->setAccount((new Account())->setName('Fake account')->setCurrency('EUR'))
            ->setLabel($label)
            ->setAmount(-42.0)
            ->setCreatedAt(new \DateTime('2025-04-02'));
    }

    public function testAnUncategorizedTransactionGetsTheMatchingSubCategory(): void
    {
        $transaction = $this->createTransaction();
        $groceries = $this->createSubCategory('Groceries');
        $this->ruleChecker->method('getMatchingSubCategory')->willReturn($groceries);
        $this->entityManager->expects($this->once())->method('persist')->with($transaction);

        $this->categorizer->categorizeOne($transaction);

        $this->assertSame($groceries, $transaction->getSubCategory());
        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(TransactionCategorizedEvent::class, $this->events[0]);
        $this->assertSame($transaction, $this->events[0]->getTransaction());
    }

    public function testAnotherMatchingSubCategoryReplacesTheOldOne(): void
    {
        $rent = $this->createSubCategory('Rent');
        $groceries = $this->createSubCategory('Groceries');
        $transaction = $this->createTransaction()->setSubCategory($rent);
        $this->ruleChecker->method('getMatchingSubCategory')->willReturn($groceries);

        $this->categorizer->categorizeOne($transaction);

        $this->assertSame($groceries, $transaction->getSubCategory());
        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(TransactionCategoryChangedEvent::class, $this->events[0]);
        $this->assertSame($transaction, $this->events[0]->getTransaction());
        $this->assertSame($rent, $this->events[0]->getOldSubCategory());
    }

    public function testMatchingTheCurrentSubCategoryDispatchesNothing(): void
    {
        $groceries = $this->createSubCategory('Groceries');
        $transaction = $this->createTransaction()->setSubCategory($groceries);
        $this->ruleChecker->method('getMatchingSubCategory')->willReturn($groceries);

        $this->categorizer->categorizeOne($transaction);

        $this->assertSame($groceries, $transaction->getSubCategory());
        $this->assertSame([], $this->events);
    }

    public function testNoMatchingRuleLeavesTheTransactionAlone(): void
    {
        $rent = $this->createSubCategory('Rent');
        $transaction = $this->createTransaction()->setSubCategory($rent);
        $this->ruleChecker->method('getMatchingSubCategory')->willReturn(null);
        $this->entityManager->expects($this->never())->method('persist');

        $this->categorizer->categorizeOne($transaction);

        // A transaction that no rule matches anymore keeps its category.
        $this->assertSame($rent, $transaction->getSubCategory());
        $this->assertSame([], $this->events);
    }

    public function testConflictingRulesAreReportedAndLeaveTheTransactionAlone(): void
    {
        $transaction = $this->createTransaction();
        $rules = [new SubCategoryTransactionRule(), new SubCategoryTransactionRule()];
        $this->ruleChecker
            ->method('getMatchingSubCategory')
            ->willThrowException(new TransactionMatchesMultipleRulesException($transaction, $rules));
        $this->entityManager->expects($this->never())->method('persist');

        $this->categorizer->categorizeOne($transaction);

        $this->assertNull($transaction->getSubCategory());
        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(TransactionMatchesMultipleRulesEvent::class, $this->events[0]);
        $this->assertSame($transaction, $this->events[0]->getTransaction());
        $this->assertSame($rules, $this->events[0]->getRules());
    }

    public function testCategorizeAllSyncGoesThroughEveryTransactionThenFlushesOnce(): void
    {
        $biocoop = $this->createTransaction('Biocoop');
        $unknown = $this->createTransaction('Unknown shop');
        $groceries = $this->createSubCategory('Groceries');
        $this->transactionRepository
            ->method('findAllNotManuallyCategorized')
            ->willReturn([$biocoop, $unknown]);
        $this->ruleChecker
            ->method('getMatchingSubCategory')
            ->willReturnCallback(fn (Transaction $transaction) => $transaction === $biocoop ? $groceries : null);
        $this->entityManager->expects($this->once())->method('flush');

        $this->categorizer->categorizeAllSync();

        $this->assertSame($groceries, $biocoop->getSubCategory());
        $this->assertNull($unknown->getSubCategory());
        $this->assertCount(1, $this->events);
    }

    public function testCategorizeAllAsyncSpreadsTheWorkOverTheLoopAndEndsWithAGlobalEvent(): void
    {
        $biocoop = $this->createTransaction('Biocoop');
        $carrefour = $this->createTransaction('Carrefour');
        $groceries = $this->createSubCategory('Groceries');
        $this->transactionRepository
            ->method('findAllNotManuallyCategorized')
            ->willReturn([$biocoop, $carrefour]);
        $this->ruleChecker->method('getMatchingSubCategory')->willReturn($groceries);

        // The web socket server is a long-running process: the database connection
        // may have dropped and the rules may have changed since it started.
        $this->connectionKeeper->expects($this->once())->method('keepAlive');
        $this->entityManager->expects($this->once())->method('clear');
        $this->ruleChecker->expects($this->once())->method('setRules');
        $this->entityManager->expects($this->once())->method('flush');

        $loop = new StreamSelectLoop();
        $this->categorizer->categorizeAllAsync($loop);

        // Nothing happens until the loop gets a chance to run.
        $this->assertNull($biocoop->getSubCategory());
        $this->assertCount(0, $this->events);

        $loop->run();

        $this->assertSame($groceries, $biocoop->getSubCategory());
        $this->assertSame($groceries, $carrefour->getSubCategory());
        $this->assertCount(3, $this->events);
        $this->assertInstanceOf(TransactionCategorizedEvent::class, $this->events[0]);
        $this->assertInstanceOf(TransactionCategorizedEvent::class, $this->events[1]);
        $this->assertInstanceOf(TransactionsCategorizedEvent::class, $this->events[2]);
    }

    public function testCategorizeAllAsyncWithNoTransactionStillEndsWithTheGlobalEvent(): void
    {
        $this->transactionRepository->method('findAllNotManuallyCategorized')->willReturn([]);
        $this->entityManager->expects($this->once())->method('flush');

        $loop = new StreamSelectLoop();
        $this->categorizer->categorizeAllAsync($loop);
        $loop->run();

        $this->assertCount(1, $this->events);
        $this->assertInstanceOf(TransactionsCategorizedEvent::class, $this->events[0]);
    }
}
