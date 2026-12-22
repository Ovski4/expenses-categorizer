<?php

namespace App\Dto;

use App\Entity\Account;

/**
 * The accounts one can pick for a graph, and the picked ones.
 */
final readonly class AccountSelection
{
    /**
     * @param bool                         $oneCurrency whether the accounts of a single currency are shown at a time
     * @param array<string, list<Account>> $available   the open ones, indexed by currency
     * @param Account[]                    $selected    along with the closed ones when every account is selected
     * @param Account[]                    $ticked      the picked ones in every currency, when only one is displayed
     * @param array<string, mixed>         $parameters  keeps the selection from one page to the next
     */
    public function __construct(
        public bool $oneCurrency,
        public array $available,
        public array $selected,
        public bool $isEverySelected,
        public array $ticked,
        public string $currency,
        public array $parameters,
    ) {
    }
}
