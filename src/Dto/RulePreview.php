<?php

namespace App\Dto;

use App\Entity\Transaction;

class RulePreview
{
    /**
     * @param int           $manualCount the matches categorized by hand, that rules leave alone
     * @param Transaction[] $latest
     */
    public function __construct(
        public readonly int $count,
        public readonly int $manualCount,
        public readonly array $latest,
    ) {
    }
}
