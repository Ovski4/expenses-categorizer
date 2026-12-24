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
     * @param list<Account>                $hidden      the available ones to hide, not open during the displayed period
     */
    public function __construct(
        public bool $oneCurrency,
        public array $available,
        public array $selected,
        public bool $isEverySelected,
        public array $ticked,
        public string $currency,
        public array $parameters,
        public array $hidden = [],
    ) {
    }

    /**
     * Hides the accounts that were not open during the period. They are still part of the selection:
     * the ones picked count in the other periods, and the ones left out stay out.
     */
    public function during(\DateTimeInterface $from, \DateTimeInterface $to): self
    {
        $hidden = array_values(array_filter(
            array_merge(...array_values($this->available)),
            fn (Account $account) => !$account->isOpenBetween($from, $to)
        ));

        return new self($this->oneCurrency, $this->available, $this->selected, $this->isEverySelected, $this->ticked, $this->currency, $this->parameters, $hidden);
    }
}
