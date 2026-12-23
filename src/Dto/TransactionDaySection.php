<?php

namespace App\Dto;

use App\Entity\Transaction;

/**
 * A section of the transaction list: every transaction of a given day.
 */
class TransactionDaySection
{
    public int $count = 0;

    /**
     * @var array<string, float> total amounts indexed by currency
     */
    public array $totals = [];

    /**
     * @var Transaction[] only filled for the days of the displayed page
     */
    public array $transactions = [];

    public function __construct(public readonly \DateTimeImmutable $date)
    {
    }
}
