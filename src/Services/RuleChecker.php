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
     * @var SubCategoryTransactionRule[]
     */
    private array $rules;

    public function __construct(SubCategoryTransactionRuleRepository $repository)
    {
        $this->repository = $repository;
        $this->setRules();
    }

    public function setRules(): void
    {
        $this->rules = $this->repository->findAll()
        ;
    }

    public function getMatchingSubCategory(Transaction $transaction): ?SubCategory
    {
        $matchingRules = [];

        foreach ($this->rules as $rule) {
            if ($this->ruleMatchesTransaction($rule, $transaction)) {
                $matchingRules[] = $rule;
            }
        }

        $bestRule = $this->getBestRule($transaction, $matchingRules);

        return null === $bestRule ? null : $bestRule->getSubCategory();
    }

    private function ruleMatchesTransaction(SubCategoryTransactionRule $rule, Transaction $transaction): bool
    {
        // label is not within rule "contains" property (ignoring case, accents and spacing)
        $normalizedTransactionLabel = self::normalize($transaction->getLabel());
        $normalizedRuleContains = self::normalize($rule->getContains());
        if (false === strpos($normalizedTransactionLabel, $normalizedRuleContains)) {
            return false;
        }

        // types differ
        if ($transaction->getType() !== $rule->getTransactionType()) {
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
