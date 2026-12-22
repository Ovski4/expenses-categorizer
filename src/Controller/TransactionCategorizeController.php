<?php

namespace App\Controller;

use App\Dto\TransactionDay;
use App\Entity\Transaction;
use App\Event\TransactionCategorizedEvent;
use App\Event\TransactionCategoryChangedEvent;
use App\Event\TransactionMatchesMultipleRulesEvent;
use App\Repository\TransactionRepository;
use App\Services\TransactionCategorizer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/transaction')]
class TransactionCategorizeController extends AbstractController
{
    #[Route('/categorize', name: 'transaction_categorize', methods: ['PATCH', 'GET'])]
    public function categorize(Request $request, TransactionCategorizer $transactionCategorizer, EventDispatcherInterface $dispatcher, TransactionRepository $transactionRepository): Response
    {
        if ($request->isMethod('PATCH')) {
            $transactions = [];
            $errors = [];

            $dispatcher->addListener(
                TransactionCategorizedEvent::NAME,
                function (TransactionCategorizedEvent $event) use (&$transactions) {
                    $transactions[] = $event->getTransaction();
                }
            );

            $dispatcher->addListener(
                TransactionCategoryChangedEvent::NAME,
                function (TransactionCategoryChangedEvent $event) use (&$transactions) {
                    $transaction = clone $event->getTransaction();
                    $subCategory = clone $transaction->getSubCategory();
                    $subCategory->setName(sprintf(
                        '%s -> %s',
                        $event->getOldSubCategory(),
                        $transaction->getSubCategory()->getName()
                    ));
                    $transaction->setSubCategory($subCategory);

                    $transactions[] = $transaction;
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
            $conflictIds = array_map(
                fn (array $error) => (string) $error['transaction']->getId(),
                $errors
            );

            return $this->render('transaction/categorize.html.twig', [
                'days' => $this->groupByDay($transactions),
                'categorized_count' => count($transactions),
                'errors' => $errors,
                'unmatched_transactions' => array_filter(
                    $transactionRepository->findUncategorized(),
                    fn (Transaction $transaction) => !in_array((string) $transaction->getId(), $conflictIds, true)
                ),
            ]);
        }

        return $this->render('transaction/categorize.html.twig');
    }

    /**
     * @param Transaction[] $transactions
     *
     * @return array<string, TransactionDay> latest first
     */
    private function groupByDay(array $transactions): array
    {
        $days = [];

        foreach ($transactions as $transaction) {
            $date = $transaction->getCreatedAt()->format('Y-m-d');
            $days[$date] ??= new TransactionDay(new \DateTimeImmutable($date));
            $days[$date]->transactions[] = $transaction;
        }

        krsort($days);

        return $days;
    }
}
