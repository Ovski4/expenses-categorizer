<?php

namespace App\Services;

use App\Dto\AccountSelection;
use App\Entity\Account;
use App\Repository\AccountRepository;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads the accounts and the currency of a graph from the query string.
 *
 * Every account is selected by default, in the currency of the last used one.
 * Closed accounts cannot be picked, except for the past spending when their closing
 * date is known. The other ones only count when every account is selected, otherwise
 * the past would be incomplete.
 */
class AccountSelector
{
    public function __construct(private readonly AccountRepository $accountRepository)
    {
    }

    /**
     * Spending is shown one currency at a time. The displayed period depends on the
     * selected accounts: once known, use it to leave out the ones that were not open.
     */
    public function selectForSpending(Request $request): AccountSelection
    {
        $accounts = array_filter($this->findAccounts(), fn (Account $account) => $account->getType()->isForSpending());

        return $this->select($request, $accounts, true);
    }

    public function selectForAssets(Request $request): AccountSelection
    {
        return $this->select($request, $this->findAccounts(), false);
    }

    /**
     * @return Account[]
     */
    private function findAccounts(): array
    {
        return $this->accountRepository->findBy([], ['name' => 'asc']);
    }

    /**
     * @param Account[] $accounts
     */
    private function select(Request $request, array $accounts, bool $oneCurrency): AccountSelection
    {
        $today = new \DateTimeImmutable('today');
        $open = array_filter($this->accountRepository->findOpen(), fn (Account $account) => $account->isOpenBetween($today, $today));
        $available = [];
        foreach ($accounts as $account) {
            $available[(string) $account->getCurrency()] ??= [];
            if (in_array($account, $open, true) || ($oneCurrency && null !== $account->getClosedAt())) {
                $available[(string) $account->getCurrency()][] = $account;
            }
        }

        $currency = $request->query->getString('currency');
        if (!isset($available[$currency])) {
            $lastUsed = array_find($open, fn (Account $account) => in_array($account, $accounts, true));
            $currency = $lastUsed?->getCurrency() ?? (string) array_key_first($available);
        }

        $ids = $request->query->all('accounts');
        $pick = fn (array $accounts) => array_filter($accounts, fn (Account $account) => in_array($account->getId(), $ids, true));

        // Choosing one currency must not reset the choice made in the others
        $lists = $oneCurrency ? $available : [$currency => array_merge(...array_values($available))];
        $picked = array_map($pick, $lists);
        $selected = $picked[$currency] ?? [];
        $isEverySelected = [] === $selected;

        if ($isEverySelected) {
            $selected = array_filter($accounts, fn (Account $account) => !$oneCurrency || $account->getCurrency() === $currency);
        }

        return new AccountSelection(
            $oneCurrency,
            $available,
            $selected,
            $isEverySelected,
            array_merge(...array_values(array_filter($picked) + $lists)),
            $currency,
            array_filter(['currency' => $request->query->getString('currency'), 'accounts' => $ids]),
        );
    }
}
