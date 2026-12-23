<?php

namespace App\Controller;

use App\Exception\AccountNotFoundException;
use App\Form\FileToParseType;
use App\Repository\TransactionRepository;
use App\Services\FileParser\FileParserRegistry;
use App\Services\StatementUploader;
use App\Services\TransactionCategorizer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpClient\Exception\ServerException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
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
            $statementFile = $form['statement']->getData();
            $statementFile = $statementUploader->upload($statementFile);

            $parameters = [
                'statement' => $statementFile,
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

    #[Route('/validate-transactions/{parserName}/{statement}', name: 'validate_transactions', methods: ['GET', 'POST'])]
    public function validateTransactions(
        string $parserName,
        string $statement,
        Request $request,
        ?string $account,
        ?bool $saveOnlyNewTransactions,
        FileParserRegistry $registry,
        EntityManagerInterface $manager,
        TransactionRepository $transactionRepository,
        TransactionCategorizer $categorizer,
        ParameterBagInterface $params,
        TranslatorInterface $translator,
    ): Response {
        $fileParser = $registry->getFileParser($parserName);

        if (is_null($fileParser)) {
            throw new NotFoundHttpException($translator->trans('File import for "%parserName%" not available', ['%parserName%' => $parserName]));
        }

        try {
            $transactions = $fileParser->parse(
                $params->get('app.statements_dir').$statement,
                $account ? ['accountId' => $account] : []
            );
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
        } catch (ServerException $e) {
            $transactions = [];
        }

        if ($request->isMethod('POST')) {
            $importedCount = 0;
            $categorizedCount = 0;

            foreach ($transactions as $transaction) {
                if (!$saveOnlyNewTransactions || !$transactionRepository->exists($transaction)) {
                    $categorizer->categorizeOne($transaction);
                    $manager->persist($transaction);
                    ++$importedCount;
                    $categorizedCount += $transaction->isCategorized() ? 1 : 0;
                }
            }

            $manager->flush();

            $this->addFlash('success', sprintf(
                '%s %s',
                $translator->trans('transactions_imported', ['%count%' => $importedCount]),
                $translator->trans('transactions_categorized_by_rules', ['%count%' => $categorizedCount])
            ));

            return $this->redirectToRoute('transaction_index');
        }

        if (empty($transactions)) {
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

        $existingTransactions = [];
        $newTransactions = [];
        $accounts = [];

        // Some parsers read the account of each transaction from the statement, which can cover several ones
        foreach ($transactions as $transaction) {
            $transactionAccount = $transaction->getAccount();

            if (is_null($transactionAccount)) {
                throw new NotFoundHttpException($translator->trans('Account "%account%" not found', ['%account%' => $account]));
            }

            $accountId = (string) $transactionAccount->getId();
            $accounts[$accountId] ??= [
                'account' => $transactionAccount,
                'balance' => $transactionRepository->getBalanceByAccount($transactionAccount),
                'newAmount' => 0,
                'newCount' => 0,
                'toCategorizeCount' => 0,
            ];

            if ($transactionRepository->exists($transaction)) {
                $existingTransactions[] = $transaction;
            } else {
                // Only shown for now, nothing is saved before the user validates
                $categorizer->categorizeOne($transaction);
                $newTransactions[] = $transaction;
                $accounts[$accountId]['newAmount'] += $transaction->getAmount();
                ++$accounts[$accountId]['newCount'];
                $accounts[$accountId]['toCategorizeCount'] += $transaction->isCategorized() ? 0 : 1;
            }
        }

        return $this->render('transaction/import/validate_transactions.html.twig', [
            'existingTransactions' => $existingTransactions,
            'newTransactions' => $newTransactions,
            'accounts' => $accounts,
            'statement' => $statement,
            'parserName' => $parserName,
            'parserLabel' => $fileParser->getLabel(),
        ]);
    }
}
