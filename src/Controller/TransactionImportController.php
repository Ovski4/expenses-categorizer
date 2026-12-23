<?php

namespace App\Controller;

use App\Entity\Account;
use App\Entity\Transaction;
use App\Exception\AccountNotFoundException;
use App\Form\FileToParseType;
use App\Repository\AccountRepository;
use App\Repository\TransactionRepository;
use App\Services\FileParser\FileParserRegistry;
use App\Services\StatementReader;
use App\Services\StatementUploader;
use App\Services\TransactionCategorizer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/transaction/import')]
class TransactionImportController extends AbstractController
{
    #[Route('/', name: 'transaction_import_index')]
    public function index(FileParserRegistry $registry): Response
    {
        return $this->render('transaction/import/index.html.twig', [
            'parsers' => $registry->getFileParsers(),
        ]);
    }

    #[Route('/{parserName}/upload', name: 'transaction_upload_statement', methods: ['GET', 'POST'])]
    public function uploadStatement(
        Request $request,
        StatementUploader $statementUploader,
        FileParserRegistry $registry,
        TranslatorInterface $translator,
        string $parserName,
    ): Response {
        $parser = $registry->getFileParser($parserName);

        if (is_null($parser)) {
            throw new NotFoundHttpException($translator->trans('File import for "%parserName%" not available', ['%parserName%' => $parserName]));
        }

        $form = $this->createForm(FileToParseType::class, null, ['fileParser' => $parser]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $parameters = [
                'statements' => array_map($statementUploader->upload(...), $form['statements']->getData()),
                'parserName' => $parserName,
            ];

            if (isset($form['account'])) {
                $account = $form['account']->getData();
                $parameters['account'] = $account->getId();
            }

            return $this->redirect(
                $this->generateUrl('validate_transactions', $parameters)
            );
        }

        return $this->render('transaction/import/upload_statement.html.twig', [
            'form' => $form->createView(),
            'parser' => $parser,
        ]);
    }

    /**
     * @param string[] $statements
     */
    #[Route('/validate-transactions/{parserName}', name: 'validate_transactions', methods: ['GET', 'POST'])]
    public function validateTransactions(
        string $parserName,
        Request $request,
        ?string $account,
        ?bool $saveOnlyNewTransactions,
        FileParserRegistry $registry,
        StatementReader $statementReader,
        EntityManagerInterface $manager,
        AccountRepository $accountRepository,
        TransactionRepository $transactionRepository,
        TransactionCategorizer $categorizer,
        TranslatorInterface $translator,
        #[MapQueryParameter] array $statements = [],
    ): Response {
        $fileParser = $registry->getFileParser($parserName);

        if (is_null($fileParser)) {
            throw new NotFoundHttpException($translator->trans('File import for "%parserName%" not available', ['%parserName%' => $parserName]));
        }

        if (null !== $account && null === $accountRepository->find($account)) {
            throw new NotFoundHttpException($translator->trans('Account "%account%" not found', ['%account%' => $account]));
        }

        try {
            $import = $statementReader->read($fileParser, $statements, $account);
        } catch (AccountNotFoundException $e) {
            return $this->render('transaction/import/validate_transactions.html.twig', [
                'error' => sprintf(
                    '%s. %s',
                    $translator->trans($e->getMessage(), ['%search%' => $e->getAccountSearch()]),
                    $translator->trans('You need to create an account with this name or alias before importing transactions')
                ),
                'suggestionLabel' => $translator->trans('Create an account now'),
                'suggestionPath' => 'account_new',
                'suggestionPathParams' => [
                    'search' => $e->getAccountSearch(),
                ],
            ]);
        }

        $emptyFiles = array_map(StatementUploader::getOriginalName(...), $import->emptyStatements);

        // Nothing is saved before the user validates: until then, the categories are only shown
        array_map($categorizer->categorizeOne(...), $import->newTransactions);

        if ($request->isMethod('POST')) {
            $transactions = $import->newTransactions;

            if (!$saveOnlyNewTransactions) {
                array_map($categorizer->categorizeOne(...), $import->existingTransactions);
                $transactions = [...$transactions, ...$import->existingTransactions];
            }

            array_map($manager->persist(...), $transactions);
            $manager->flush();

            $categorizedCount = count(array_filter($transactions, fn (Transaction $transaction) => $transaction->isCategorized()));
            $this->addFlash('success', sprintf(
                '%s %s',
                $translator->trans('transactions_imported', ['%count%' => count($transactions)]),
                $translator->trans('transactions_categorized_by_rules', ['%count%' => $categorizedCount])
            ));

            // The files are read again: one of them may only fail now
            if ([] !== $emptyFiles) {
                $this->addFlash('warning', $translator->trans('No transactions were found in:').' '.implode(', ', $emptyFiles));
            }

            return $this->redirectToRoute('transaction_index');
        }

        if ([] === $import->newTransactions && [] === $import->existingTransactions) {
            return $this->render('transaction/import/validate_transactions.html.twig', [
                'error' => sprintf(
                    '%s %s?',
                    $translator->trans('No transactions were found. Are you sure your file is a valid'),
                    strtolower($translator->trans($fileParser->getLabel()))
                ),
                'suggestionLabel' => $translator->trans('Go back to file upload'),
                'suggestionPath' => 'transaction_upload_statement',
                'suggestionPathParams' => [
                    'parserName' => $parserName,
                ],
            ]);
        }

        $accounts = [];

        // The statements can cover several accounts
        foreach ([...$import->existingTransactions, ...$import->newTransactions] as $transaction) {
            /** @var Account $transactionAccount an imported transaction always has one */
            $transactionAccount = $transaction->getAccount();
            $accounts[(string) $transactionAccount->getId()] = $transactionAccount;
        }

        $summaries = array_map(function (Account $account) use ($import, $transactionRepository) {
            $transactions = array_filter($import->newTransactions, fn (Transaction $transaction) => $transaction->getAccount() === $account);

            return [
                'account' => $account,
                'balance' => $transactionRepository->getBalanceByAccount($account),
                'newAmount' => array_sum(array_map(fn (Transaction $transaction) => $transaction->getAmount(), $transactions)),
                'newCount' => count($transactions),
                'toCategorizeCount' => count(array_filter($transactions, fn (Transaction $transaction) => !$transaction->isCategorized())),
            ];
        }, $accounts);

        return $this->render('transaction/import/validate_transactions.html.twig', [
            'existingTransactions' => $import->existingTransactions,
            'newTransactions' => $import->newTransactions,
            'emptyFiles' => $emptyFiles,
            'fileCount' => count($statements),
            'accounts' => $summaries,
            'parserLabel' => $fileParser->getLabel(),
            // Without the files that failed: they could be read this time, and saved without having been checked
            'saveUrl' => $this->generateUrl('validate_transactions', [
                'parserName' => $parserName,
                'account' => $account,
                'statements' => array_values(array_diff($statements, $import->emptyStatements)),
            ]),
        ]);
    }
}
