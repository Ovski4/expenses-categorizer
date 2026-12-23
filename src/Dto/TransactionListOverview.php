<?php

namespace App\Dto;

/**
 * What a transaction query matches, without loading the transactions.
 */
class TransactionListOverview
{
    public int $count = 0;

    public int $uncategorizedCount = 0;

    /**
     * @var array<string, TransactionDaySection> days indexed by date (Y-m-d), latest first
     */
    public array $days = [];
}
