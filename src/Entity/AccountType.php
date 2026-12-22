<?php

namespace App\Entity;

enum AccountType: string
{
    case Checking = 'checking';
    case CreditCard = 'credit_card';
    case Savings = 'savings';
    case Investment = 'investment';

    public function getLabel(): string
    {
        return match ($this) {
            self::Checking => 'Checking account',
            self::CreditCard => 'Credit card',
            self::Savings => 'Savings',
            self::Investment => 'Investment',
        };
    }

    /**
     * Money is only spent from some accounts. The others are just part of the assets.
     */
    public function isForSpending(): bool
    {
        return self::Checking === $this || self::CreditCard === $this;
    }
}
