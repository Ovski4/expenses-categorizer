<?php

namespace App\Entity;

/**
 * How much can be done about an expense, or how predictable a revenue is.
 */
enum BudgetLevel: string
{
    /** Committed in advance, or received every month */
    case Fixed = 'fixed';

    /** Cannot be avoided, but the amount can be reduced */
    case Essential = 'essential';

    /** Can be avoided or postponed */
    case Optional = 'optional';

    /** For revenues only */
    case Variable = 'variable';

    public function getLabel(): string
    {
        return match ($this) {
            self::Fixed => 'Fixed',
            self::Essential => 'Essential',
            self::Optional => 'Optional',
            self::Variable => 'Variable',
        };
    }

    public static function getDefault(string $transactionType): self
    {
        return TransactionType::REVENUES === $transactionType ? self::Variable : self::Optional;
    }

    public function isAllowedFor(string $transactionType): bool
    {
        return self::Fixed === $this || (self::Variable === $this) === (TransactionType::REVENUES === $transactionType);
    }
}
