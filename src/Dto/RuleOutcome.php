<?php

namespace App\Dto;

use App\Entity\SubCategoryTransactionRule;
use App\Entity\Transaction;

/**
 * What a rule matches, and the matches it does not decide for.
 */
class RuleOutcome
{
    public int $count = 0;

    /**
     * Categorized by hand, rules leave them alone.
     */
    public int $manualCount = 0;

    /**
     * Known once the rule is applied.
     */
    public int $categorizedCount = 0;

    public int $conflictCount = 0;

    /**
     * @var array<string, SubCategoryTransactionRule> indexed by id
     */
    public array $conflictingRules = [];

    public int $overruledCount = 0;

    /**
     * @var array<string, SubCategoryTransactionRule> with a higher priority, indexed by id
     */
    public array $overrulingRules = [];

    /**
     * @var Transaction[]
     */
    public array $latest = [];

    /**
     * @param SubCategoryTransactionRule[] $winners the rules that decide for one of the matches
     */
    public function addWinners(SubCategoryTransactionRule $rule, array $winners): void
    {
        $rivals = [];
        $subCategories = [];

        foreach ($winners as $winner) {
            $subCategories[(string) $winner->getSubCategory()->getId()] = true;

            if ($winner->getSubCategory() !== $rule->getSubCategory()) {
                $rivals[(string) $winner->getId()] = $winner;
            }
        }

        if (count($subCategories) > 1) {
            ++$this->conflictCount;
            $this->conflictingRules += $rivals;
        } elseif ([] !== $rivals) {
            ++$this->overruledCount;
            $this->overrulingRules += $rivals;
        }
    }
}
