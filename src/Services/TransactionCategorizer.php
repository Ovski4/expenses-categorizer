<?php

namespace App\Services;

use App\Entity\Transaction;
use App\Event\TransactionCategorizedEvent;
use App\Event\TransactionCategoryChangedEvent;
use App\Event\TransactionMatchesMultipleRulesEvent;
use App\Exception\TransactionMatchesMultipleRulesException;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class TransactionCategorizer
{
    private RuleChecker $ruleChecker;
    private EntityManagerInterface $entityManager;
    private TransactionRepository $transactionRepository;
    private EventDispatcherInterface $dispatcher;

    public function __construct(
        RuleChecker $ruleChecker,
        EntityManagerInterface $entityManager,
        TransactionRepository $transactionRepository,
        EventDispatcherInterface $dispatcher,
    ) {
        $this->ruleChecker = $ruleChecker;
        $this->entityManager = $entityManager;
        $this->transactionRepository = $transactionRepository;
        $this->dispatcher = $dispatcher;
    }

    /**
     * Nothing is saved here: flushing (and persisting a new transaction) is up to the caller.
     */
    public function categorizeOne(Transaction $transaction): void
    {
        try {
            $newSubCategory = $this->ruleChecker->getMatchingSubCategory($transaction);
        } catch (TransactionMatchesMultipleRulesException $e) {
            $this->dispatcher->dispatch(
                new TransactionMatchesMultipleRulesEvent($e->getTransaction(), $e->getRules()),
                TransactionMatchesMultipleRulesEvent::NAME
            );

            $newSubCategory = null;
        }

        if (null !== $newSubCategory) {
            $oldSubCategory = $transaction->getSubCategory();
            $transaction->setSubCategory($newSubCategory);

            if (null === $oldSubCategory) {
                $this->dispatcher->dispatch(
                    new TransactionCategorizedEvent($transaction),
                    TransactionCategorizedEvent::NAME
                );
            } elseif ($oldSubCategory !== $newSubCategory) {
                $this->dispatcher->dispatch(
                    new TransactionCategoryChangedEvent($transaction, $oldSubCategory),
                    TransactionCategoryChangedEvent::NAME
                );
            }
        }
    }

    public function categorizeAllSync(): void
    {
        $transactions = $this->transactionRepository->findAllNotManuallyCategorized();

        foreach ($transactions as $transaction) {
            $this->categorizeOne($transaction);
        }

        $this->entityManager->flush();
    }
}
