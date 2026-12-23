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

    /**
     * Whether a rule made from the label and the sub category of a transaction would match others.
     */
    public function hasSimilarTransactions(Transaction $transaction): bool
    {
        $rule = (new SubCategoryTransactionRule())
            ->setContains($transaction->getLabel())
            ->setSubCategory($transaction->getSubCategory())
        ;

        // The transaction itself is one of the matches
        return count($this->findMatches($rule)) > 1;
    }

    public function preview(SubCategoryTransactionRule $rule): RulePreview
    {
        $matches = $this->findMatches($rule);
        $preview = new RulePreview();
        $preview->count = count($matches);
        $preview->latest = $this->findTransactions(array_column(array_slice($matches, 0, self::PREVIEW_LENGTH), 'id'));

        foreach ($matches as $match) {
            if ($match['categorizedManually']) {
                ++$preview->manualCount;
                continue;
            }

            // Every rule is a rival until a sub category is chosen
            $rivals = null === $rule->getSubCategory() ? [] : $this->ruleChecker->findRivals($rule, $match['transaction']);
            $rivals = array_column(
                array_map(fn (SubCategoryTransactionRule $rival) => [(string) $rival->getId(), $rival], $rivals),
                1,
                0
            );

            if ([] === $rivals) {
                continue;
            }

            if (reset($rivals)->getPriority() === $rule->getPriority()) {
                ++$preview->conflictCount;
                $preview->conflictingRules += $rivals;
            } else {
                ++$preview->overruledCount;
                $preview->overrulingRules += $rivals;
            }
        }

        return $preview;
    }

    /**
     * Categorizes the transactions a rule matches, except the ones categorized by hand.
     * The other rules still count: one with a higher priority wins, one with the same is a conflict.
     *
     * @return array{categorized: int, conflicts: int, overruled: int}
     */
    public function apply(SubCategoryTransactionRule $rule): array
    {
        $result = ['categorized' => 0, 'conflicts' => 0, 'overruled' => 0];
        $matches = array_filter($this->findMatches($rule), fn (array $match) => !$match['categorizedManually']);

        foreach ($this->findTransactions(array_column($matches, 'id')) as $transaction) {
            $oldSubCategory = $transaction->getSubCategory();
            $rivals = $this->ruleChecker->findRivals($rule, $transaction);
            $this->categorizer->categorizeOne($transaction);

            if ([] !== $rivals) {
                ++$result[$rivals[0]->getPriority() === $rule->getPriority() ? 'conflicts' : 'overruled'];
            } elseif ($oldSubCategory !== $transaction->getSubCategory()) {
                ++$result['categorized'];
            }
        }

        $this->entityManager->flush();

        return $result;
    }

    /**
     * @return list<array{id: UuidInterface, label: string, amount: float, categorizedManually: bool, transaction: Transaction}> latest first
     */
    private function findMatches(SubCategoryTransactionRule $rule): array
    {
        $rows = array_map(
            fn (array $row) => $row + [
                'transaction' => (new Transaction())->setLabel($row['label'])->setAmount($row['amount']),
            ],
            $this->transactionRepository->findAllToMatch()
        );

        return array_values(array_intersect_key(
            $rows,
            $this->ruleChecker->filterMatching($rule, array_column($rows, 'transaction'))
        ));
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
