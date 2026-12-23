<?php

namespace App\Services;

use App\Dto\StatementImport;
use App\Entity\Transaction;
use App\Exception\AccountNotFoundException;
use App\Repository\TransactionRepository;
use App\Services\FileParser\AbstractFileParser;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;

class StatementReader
{
    public function __construct(
        private readonly TransactionRepository $transactionRepository,
        #[Autowire('%app.statements_dir%')]
        private readonly string $statementsDirectory,
    ) {
    }

    /**
     * @param string[] $statements
     *
     * @throws AccountNotFoundException
     */
    public function read(AbstractFileParser $fileParser, array $statements, ?string $accountId): StatementImport
    {
        $import = new StatementImport();
        $seenCounts = [];

        foreach ($statements as $statement) {
            $transactions = $this->parse($fileParser, $statement, $accountId);

            if ([] === $transactions) {
                $import->emptyStatements[] = $statement;
            }

            $counts = [];

            foreach ($transactions as $transaction) {
                // A statement can have identical transactions: only the ones previous statements also have are repeated
                $key = $this->getKey($transaction);
                $counts[$key] = ($counts[$key] ?? 0) + 1;
                $seenCount = $seenCounts[$key] ?? 0;
                $seenCounts[$key] = max($seenCount, $counts[$key]);

                if ($counts[$key] <= $seenCount || $this->transactionRepository->exists($transaction)) {
                    $import->existingTransactions[] = $transaction;
                } else {
                    $import->newTransactions[] = $transaction;
                }
            }
        }

        return $import;
    }

    /**
     * @return Transaction[]
     */
    private function parse(AbstractFileParser $fileParser, string $statement, ?string $accountId): array
    {
        try {
            return $fileParser->parse(
                // The name comes from the url: never leave the directory of the statements
                $this->statementsDirectory.basename($statement),
                null === $accountId ? [] : ['accountId' => $accountId]
            );
        } catch (HttpExceptionInterface|TimeoutExceptionInterface) {
            // Reported as an empty statement, for the other ones to be imported
            return [];
        }
    }

    private function getKey(Transaction $transaction): string
    {
        return implode('|', [
            $transaction->getAccount()->getId(),
            $transaction->getCreatedAt()->format('Y-m-d'),
            $transaction->getAmount(),
            $transaction->getLabel(),
        ]);
    }
}
