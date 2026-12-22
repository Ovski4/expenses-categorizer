<?php

namespace App\Services;

use App\Dto\AccountSelection;
use App\Entity\Account;
use App\Repository\AccountRepository;
use App\Repository\TransactionRepository;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads the accounts and the currency of a graph from the query string.
 *
 * Every account is selected by default, in the currency of the last transaction.
 */
class AccountSelector
{
    public function __construct(
        private readonly AccountRepository $accountRepository,
        private readonly TransactionRepository $transactionRepository,
    ) {
    }

    /**
     * Spending is shown one currency at a time.
     */
    public function selectForSpending(Request $request): AccountSelection
    {
        $accounts = array_filter($this->accountRepository->findOpen(), fn (Account $account) => $account->getType()->isForSpending());

        return $this->select($request, $accounts, true);
    }

    public function selectForAssets(Request $request): AccountSelection
    {
        return $this->select($request, $this->accountRepository->findOpen(), false);
    }

    /**
     * @param Account[] $accounts
     */
    private function select(Request $request, array $accounts, bool $oneCurrency): AccountSelection
    {
        $available = [];
        foreach ($accounts as $account) {
            $available[(string) $account->getCurrency()][] = $account;
        }

        $currency = $request->query->getString('currency');
        if (!isset($available[$currency])) {
            $lastTransaction = $this->transactionRepository->findOneBy(['account' => $accounts], ['createdAt' => 'desc']);
            $currency = $lastTransaction?->getAccount()?->getCurrency() ?? (string) array_key_first($available);
        }

        $ids = $request->query->all('accounts');
        $pick = fn (array $accounts) => array_filter($accounts, fn (Account $account) => in_array($account->getId(), $ids, true)) ?: $accounts;

        $selected = $oneCurrency ? $pick($available[$currency] ?? []) : $pick($accounts);
        $ticked = $oneCurrency ? array_merge(...array_values(array_map($pick, $available))) : $selected;

        return new AccountSelection(
            $available,
            $selected,
            $ticked,
            $currency,
            array_filter(['currency' => $request->query->getString('currency'), 'accounts' => $ids]),
        );
    }
}
