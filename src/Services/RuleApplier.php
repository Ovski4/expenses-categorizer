<?php

namespace App\Services;

use App\Dto\RulePreview;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\Transaction;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\UuidInterface;

class RuleApplier
{
    private const PREVIEW_LENGTH = 5;

    public function __construct(
        private readonly RuleChecker $ruleChecker,
        private readonly TransactionCategorizer $categorizer,
        private readonly TransactionRepository $transactionRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function preview(SubCategoryTransactionRule $rule): RulePreview
    {
        $matches = $this->findMatches($rule);

        return new RulePreview(
            count($matches),
            count(array_filter(array_column($matches, 'categorizedManually'))),
            $this->findTransactions(array_column(array_slice($matches, 0, self::PREVIEW_LENGTH), 'id'))
        );
    }

    /**
     * Categorizes the transactions a rule matches, except the ones categorized by hand.
     * The other rules still count: one with a higher priority wins.
     *
     * @return array{categorized: int, skipped: int} skipped because of another rule
     */
    public function apply(SubCategoryTransactionRule $rule): array
    {
        $result = ['categorized' => 0, 'skipped' => 0];
        $matches = array_filter($this->findMatches($rule), fn (array $row) => !$row['categorizedManually']);

        foreach ($this->findTransactions(array_column($matches, 'id')) as $transaction) {
            $oldSubCategory = $transaction->getSubCategory();
            $this->categorizer->categorizeOne($transaction);

            if ($transaction->getSubCategory() !== $rule->getSubCategory()) {
                ++$result['skipped'];
            } elseif ($oldSubCategory !== $rule->getSubCategory()) {
                ++$result['categorized'];
            }
        }

        $this->entityManager->flush();

        return $result;
    }

    /**
     * @return list<array{id: UuidInterface, label: string, amount: float, categorizedManually: bool}> latest first
     */
    private function findMatches(SubCategoryTransactionRule $rule): array
    {
        $rows = $this->transactionRepository->findAllToMatch();
        $transactions = array_map(
            fn (array $row) => (new Transaction())->setLabel($row['label'])->setAmount($row['amount']),
            $rows
        );

        return array_values(array_intersect_key($rows, $this->ruleChecker->filterMatching($rule, $transactions)));
    }

    /**
     * @param UuidInterface[] $ids
     *
     * @return Transaction[]
     */
    private function findTransactions(array $ids): array
    {
        return $this->transactionRepository->findBy(['id' => $ids], ['createdAt' => 'desc', 'label' => 'asc']);
    }
}
