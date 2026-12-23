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
     * @var array<string, SubCategoryTransactionRule> with the same priority, indexed by id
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
     * @param non-empty-list<SubCategoryTransactionRule> $rivals of the rule for one transaction, all with the same priority
     */
    public function addRivals(SubCategoryTransactionRule $rule, array $rivals): void
    {
        $rivalsById = [];

        foreach ($rivals as $rival) {
            $rivalsById[(string) $rival->getId()] = $rival;
        }

        if ($rivals[0]->getPriority() === $rule->getPriority()) {
            ++$this->conflictCount;
            $this->conflictingRules += $rivalsById;
        } else {
            ++$this->overruledCount;
            $this->overrulingRules += $rivalsById;
        }
    }
}
