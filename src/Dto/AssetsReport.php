<?php

namespace App\Dto;

use App\Entity\Account;

/**
 * What the accounts of a currency hold. Months look like 2026-12.
 */
class AssetsReport
{
    public const CHECKING_AND_CREDIT = 'Checking and credit';

    public float $balance = 0.0;

    /**
     * @var float since the start of the year
     */
    public float $change = 0.0;

    /**
     * @var list<array{account: Account, balance: float, change: float}>
     */
    public array $accounts = [];

    /**
     * @var array<string, array<string, float>> balances at the end of each month, indexed by kind of account
     */
    public array $history = [];

    /**
     * @param string[] $months
     */
    public function __construct(public readonly array $months)
    {
    }

    public function hasHistory(): bool
    {
        foreach ($this->history as $balances) {
            foreach ($balances as $balance) {
                if (abs($balance) >= 0.005) {
                    return true;
                }
            }
        }

        return false;
    }
}
