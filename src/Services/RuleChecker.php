<?php

namespace App\Services;

use App\Entity\Operator;
use App\Entity\SubCategory;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\Transaction;
use App\Exception\TransactionMatchesMultipleRulesException;
use App\Repository\SubCategoryTransactionRuleRepository;

class RuleChecker
{
    private SubCategoryTransactionRuleRepository $repository;

    /**
     * Loaded at the first use, for a rule saved during the request to be included.
     *
     * @var SubCategoryTransactionRule[]|null
     */
    private ?array $rules = null;

    /**
     * Normalized "contains" property of the rules, with the same keys as $rules.
     *
     * @var string[]
     */
    private array $normalizedContains;

    public function __construct(SubCategoryTransactionRuleRepository $repository)
    {
        $this->repository = $repository;
    }

    private function setRules(): void
    {
        $this->rules = $this->repository->findAll();

        // Normalizing is slow: do it once per rule, not once per rule and transaction
        $this->normalizedContains = array_map(
            fn (SubCategoryTransactionRule $rule) => self::normalize($rule->getContains()),
            $this->rules
        );
    }

    /**
     * The transactions a rule matches, whatever the other rules say. Keys are preserved.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, Transaction> $transactions
     *
     * @return array<TKey, Transaction>
     */
    public function filterMatching(SubCategoryTransactionRule $rule, array $transactions): array
    {
        $contains = self::normalize($rule->getContains());

        return array_filter(
            $transactions,
            fn (Transaction $transaction) => str_contains(self::normalize($transaction->getLabel()), $contains)
                && $this->ruleMatchesTypeAndAmount($rule, $transaction)
        );
    }

    public function getMatchingSubCategory(Transaction $transaction): ?SubCategory
    {
        return $this->getBestRule($transaction, $this->findMatchingRules($transaction))?->getSubCategory();
    }

    /**
     * The rules that keep another one from deciding for a transaction it matches: they put the
     * transaction in another sub category, with a higher priority, or with the same one (a conflict).
     *
     * @return SubCategoryTransactionRule[] all with the same priority
     */
    public function findRivals(SubCategoryTransactionRule $rule, Transaction $transaction): array
    {
        $otherRules = $this->filterRulesWithHighestPriorities(array_filter(
            $this->findMatchingRules($transaction),
            fn (SubCategoryTransactionRule $otherRule) => $otherRule !== $rule
        ));

        return array_values(array_filter(
            $otherRules,
            fn (SubCategoryTransactionRule $otherRule) => $otherRule->getPriority() >= $rule->getPriority()
                && $otherRule->getSubCategory() !== $rule->getSubCategory()
        ));
    }

    /**
     * @return SubCategoryTransactionRule[]
     */
    private function findMatchingRules(Transaction $transaction): array
    {
        if (null === $this->rules) {
            $this->setRules();
        }

        $matchingRules = [];
        $normalizedLabel = self::normalize($transaction->getLabel());

        foreach ($this->rules as $key => $rule) {
            // label does not include the rule "contains" property (ignoring case, accents and spacing)
            if (!str_contains($normalizedLabel, $this->normalizedContains[$key])) {
                continue;
            }

            if ($this->ruleMatchesTypeAndAmount($rule, $transaction)) {
                $matchingRules[] = $rule;
            }
        }

        return $matchingRules;
    }

    private function ruleMatchesTypeAndAmount(SubCategoryTransactionRule $rule, Transaction $transaction): bool
    {
        // types differ (a rule being written may not have a sub category yet)
        if (null !== $rule->getSubCategory() && $transaction->getType() !== $rule->getTransactionType()) {
            return false;
        }

        $ruleOperator = $rule->getOperator();
        $ruleAmount = $rule->getAmount();
        $transactionAmount = $transaction->getAmount();

        if (null !== $ruleAmount && null !== $ruleOperator) {
            if (Operator::EQUALS == $ruleOperator && $transactionAmount !== $ruleAmount) {
                return false;
            }

            if (Operator::GREATER_THAN_OR_EQUAL == $ruleOperator && $transactionAmount < $ruleAmount) {
                return false;
            }

            if (Operator::LOWER_THAN_OR_EQUAL == $ruleOperator && $transactionAmount > $ruleAmount) {
                return false;
            }
        }

        return true;
    }

    /**
     * Lowercase (accented letters included), strip accents, and collapse any run
     * of whitespace (non-breaking spaces included) into a single space.
     * "PRÉLÈVEMENT\u{00A0} EDF" becomes "prelevement edf".
     */
    private static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);

        if (false !== $decomposed) {
            // FORM_D splits "é" into "e" + a combining accent (category Mn), removed here
            $text = preg_replace('/\p{Mn}+/u', '', $decomposed) ?? $text;
        }

        // preg_replace returns null on invalid UTF-8: keep the text as is then
        return trim(preg_replace('/[\s\p{Zs}]+/u', ' ', $text) ?? $text);
    }

    /**
     * @param SubCategoryTransactionRule[] $rules
     */
    private function getBestRule(Transaction $transaction, array $rules): ?SubCategoryTransactionRule
    {
        $rules = $this->filterRulesWithHighestPriorities($rules);

        if (!$this->allRulesHaveTheSameSubCategory($rules)) {
            throw new TransactionMatchesMultipleRulesException($transaction, $rules);
        }

        return $rules[0] ?? null;
    }

    /**
     * @param SubCategoryTransactionRule[] $rules
     *
     * @return SubCategoryTransactionRule[]
     */
    private function filterRulesWithHighestPriorities(array $rules): array
    {
        $filteredRules = [];
        $highestPriority = $this->getHighestPriorityValue($rules);

        foreach ($rules as $rule) {
            if ($rule->getPriority() === $highestPriority) {
                $filteredRules[] = $rule;
            }
        }

        return $filteredRules;
    }

    /**
     * @param SubCategoryTransactionRule[] $rules
     */
    private function getHighestPriorityValue(array $rules): ?int
    {
        $highestPriority = null;

        foreach ($rules as $rule) {
            if (null === $highestPriority) {
                $highestPriority = $rule->getPriority();
            } elseif ($rule->getPriority() > $highestPriority) {
                $highestPriority = $rule->getPriority();
            }
        }

        return $highestPriority;
    }

    /**
     * @param SubCategoryTransactionRule[] $rules
     */
    private function allRulesHaveTheSameSubCategory(array $rules): bool
    {
        $subCategory = null;

        foreach ($rules as $rule) {
            if (null === $subCategory) {
                $subCategory = $rule->getSubCategory();
            } elseif ($subCategory != $rule->getSubCategory()) {
                return false;
            }
        }

        return true;
    }
}
