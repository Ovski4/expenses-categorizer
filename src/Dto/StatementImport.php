<?php

namespace App\Dto;

use App\Entity\Transaction;

/**
 * What was found in the statements uploaded together.
 */
class StatementImport
{
    /**
     * @var Transaction[]
     */
    public array $newTransactions = [];

    /**
     * @var Transaction[] already saved, or read in a previous statement
     */
    public array $existingTransactions = [];

    /**
     * @var string[]
     */
    public array $emptyStatements = [];
}
