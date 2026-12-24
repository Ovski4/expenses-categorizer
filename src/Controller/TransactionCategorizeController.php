<?php

namespace App\Controller;

use App\Entity\Transaction;
use App\Event\TransactionCategorizedEvent;
use App\Event\TransactionCategoryChangedEvent;
use App\Event\TransactionMatchesMultipleRulesEvent;
use App\Repository\TransactionRepository;
use App\Services\TransactionCategorizer;
use App\Services\TransactionDayLister;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/transaction')]
class TransactionCategorizeController extends AbstractController
{
    private const UNMATCHED_SHOWN = 20;

    #[Route('/categorize', name: 'transaction_categorize', methods: ['PATCH', 'GET'])]
    public function categorize(Request $request, TransactionCategorizer $transactionCategorizer, EventDispatcherInterface $dispatcher, TransactionRepository $transactionRepository, TransactionDayLister $dayLister): Response
    {
        if ($request->isMethod('PATCH')) {
            $transactions = [];
            $oldSubCategories = [];
            $errors = [];

            $dispatcher->addListener(
                TransactionCategorizedEvent::NAME,
                function (TransactionCategorizedEvent $event) use (&$transactions) {
                    $transactions[] = $event->getTransaction();
                }
            );

            $dispatcher->addListener(
                TransactionCategoryChangedEvent::NAME,
                function (TransactionCategoryChangedEvent $event) use (&$transactions, &$oldSubCategories) {
                    $transaction = $event->getTransaction();
                    $transactions[] = $transaction;
                    $oldSubCategories[$transaction->getId()] = $event->getOldSubCategory();
                }
            );

            $dispatcher->addListener(
                TransactionMatchesMultipleRulesEvent::NAME,
                function (TransactionMatchesMultipleRulesEvent $event) use (&$errors) {
                    $errors[] = [
                        'rules' => $event->getRules(),
                        'transaction' => $event->getTransaction(),
                    ];
                }
            );

            $transactionCategorizer->categorizeAllSync();

            usort(
                $errors,
                fn (array $a, array $b) => $b['transaction']->getCreatedAt() <=> $a['transaction']->getCreatedAt()
            );
            $conflicts = array_column($errors, 'transaction');
            $unmatched = array_filter(
                $transactionRepository->findUncategorized(),
                fn (Transaction $transaction) => !in_array($transaction, $conflicts, true)
            );

            return $this->render('transaction/categorize.html.twig', [
                'days' => $dayLister->groupByDay($transactions),
                'old_sub_categories' => $oldSubCategories,
                'categorized_count' => count($transactions),
                'errors' => $errors,
                'unmatched_count' => count($unmatched),
                // There may be thousands: the page would be slow to load
                'unmatched_transactions' => array_slice($unmatched, 0, self::UNMATCHED_SHOWN),
            ]);
        }

        return $this->render('transaction/categorize.html.twig');
    }
}
