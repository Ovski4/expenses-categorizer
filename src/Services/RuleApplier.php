<?php

namespace App\Services;

use App\Dto\RuleOutcome;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\Transaction;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;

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
     * Whether a rule made from the label and the sub category of a transaction would match others,
     * and no rule puts this label in this sub category already.
     */
    public function isRuleWorthSuggesting(Transaction $transaction): bool
    {
        foreach ($this->ruleChecker->findMatchingRules($transaction) as $matchingRule) {
            if ($matchingRule->getSubCategory() === $transaction->getSubCategory()) {
                return false;
            }
        }

        $rule = (new SubCategoryTransactionRule())
            ->setContains($transaction->getLabel())
            ->setSubCategory($transaction->getSubCategory())
        ;

        // The transaction itself is one of the matches
        return count($this->findMatches($rule)) > 1;
    }

    public function preview(SubCategoryTransactionRule $rule): RuleOutcome
    {
        $matches = $this->findMatches($rule);
        $outcome = new RuleOutcome();
        $outcome->count = count($matches);
        $outcome->latest = $this->findTransactions(array_slice(array_keys($matches), 0, self::PREVIEW_LENGTH));

        foreach ($matches as $transaction) {
            if ($transaction->isCategorizedManually()) {
                ++$outcome->manualCount;
            } elseif (null !== $rule->getSubCategory()) {
                $outcome->addWinners($rule, $this->ruleChecker->findWinners($rule, $transaction));
            }
        }

        return $outcome;
    }

    /**
     * Categorizes the transactions a rule matches, except the ones categorized by hand.
     * The other rules still count: one with a higher priority wins, one with the same is a conflict.
     */
    public function apply(SubCategoryTransactionRule $rule): RuleOutcome
    {
        $matches = $this->findMatches($rule);
        $toCategorize = array_filter($matches, fn (Transaction $transaction) => !$transaction->isCategorizedManually());
        $outcome = new RuleOutcome();
        $outcome->count = count($matches);
        $outcome->manualCount = count($matches) - count($toCategorize);

        foreach ($this->findTransactions(array_keys($toCategorize)) as $transaction) {
            $oldSubCategory = $transaction->getSubCategory();
            $this->categorizer->categorizeOne($transaction);
            $outcome->addWinners($rule, $this->ruleChecker->findWinners($rule, $transaction));

            // Another rule may have won
            if ($oldSubCategory !== $transaction->getSubCategory() && $rule->getSubCategory() === $transaction->getSubCategory()) {
                ++$outcome->categorizedCount;
            }
        }

        $this->entityManager->flush();

        return $outcome;
    }

    /**
     * Loading every transaction would be slow: these ones only have what a rule needs to be checked.
     *
     * @return array<string, Transaction> indexed by id, latest first
     */
    private function findMatches(SubCategoryTransactionRule $rule): array
    {
        $transactions = [];

        foreach ($this->transactionRepository->findAllToMatch() as $row) {
            $transactions[(string) $row['id']] = (new Transaction())
                ->setLabel($row['label'])
                ->setAmount($row['amount'])
                ->setCategorizedManually($row['categorizedManually'])
            ;
        }

        return $this->ruleChecker->filterMatching($rule, $transactions);
    }

    /**
     * @param string[] $ids
     *
     * @return Transaction[]
     */
    private function findTransactions(array $ids): array
    {
        return $this->transactionRepository->findBy(['id' => $ids], ['createdAt' => 'desc', 'label' => 'asc']);
    }
}
