<?php

namespace App\Dto;

use App\Entity\SubCategoryTransactionRule;
use App\Entity\Transaction;

/**
 * What a rule being written matches, and the matches it will not decide for.
 */
class RulePreview
{
    public int $count = 0;

    /**
     * Categorized by hand, rules leave them alone.
     */
    public int $manualCount = 0;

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
}
