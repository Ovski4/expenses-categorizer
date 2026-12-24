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
     * @param array<string, list<Account>> $available   the ones that can be picked, indexed by currency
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

    /**
     * Only offers the accounts open during the period. What is counted does not change:
     * the picked accounts may have been used in the months the period is compared with.
     */
    public function during(\DateTimeInterface $from, \DateTimeInterface $to): self
    {
        $available = array_map(
            fn (array $accounts) => array_values(array_filter($accounts, fn (Account $account) => $account->isOpenBetween($from, $to))),
            $this->available
        );

        return new self($this->oneCurrency, $available, $this->selected, $this->isEverySelected, $this->ticked, $this->currency, $this->parameters);
    }
}
