<?php

namespace App\Dto;

/**
 * What a transaction query matches, without loading the transactions.
 */
class TransactionSummary
{
    public int $count = 0;

    public int $uncategorizedCount = 0;

    /**
     * @var array<string, TransactionDay> days indexed by date (Y-m-d), latest first
     */
    public array $days = [];
}
