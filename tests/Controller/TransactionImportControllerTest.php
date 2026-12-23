<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Entity\SubCategory;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\TopCategory;
use App\Entity\Transaction;
use App\Entity\TransactionType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\Exception\TimeoutException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class TransactionImportControllerTest extends WebTestCase
{
    private const ACCOUNT_NAME = 'BAPTISTE PIERRE JOSEPH BOUCHEREAU N26';
    private const STATEMENT = 'n26-statement.pdf';

    /**
     * What the account statement parser api returns for the n26 statement.
     */
    private const PARSER_API_RESULTS = [
        [
            'account' => self::ACCOUNT_NAME,
            'date' => '02/04/2025',
            'label' => 'OVH SAS',
            'value' => -34.3,
        ],
        [
            'account' => self::ACCOUNT_NAME,
            'date' => '12/04/2025',
            'label' => 'CAMPUS.COACH',
            'value' => -15.0,
        ],
        [
            'account' => self::ACCOUNT_NAME,
            'date' => '12/04/2025',
            'label' => 'CCM LOIRE DIVATTE - Date de valeur 12.04.2025',
            'value' => -20.0,
        ],
    ];

    private KernelBrowser $client;

    private EntityManagerInterface $manager;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        $this->account = $this->createAccount();
        $this->mockParserApiResults(self::PARSER_API_RESULTS);
    }

    public function testTransactionsToImportAreListed(): void
    {
        $crawler = $this->client->request('GET', $this->getValidateTransactionsUrl());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Validate transactions');
        $this->assertSelectorTextSame('.new-count', '3');
        $this->assertSelectorTextContains('.page-subtitle', self::ACCOUNT_NAME);
        // Nothing imported yet, so the new balance is the total amount
        $this->assertSelectorTextContains('.expected-amount', '−69.30');
        $this->assertSelectorNotExists('.alert-warning');
        $this->assertSelectorNotExists('.alert-danger');

        $rows = $crawler->filter('tbody tr.item');
        $this->assertCount(3, $rows);
        $this->assertRowMatches($rows->eq(0), 'OVH SAS', '−34.30', 'Wed 2 Apr 2025');
        $this->assertRowMatches($rows->eq(1), 'CAMPUS.COACH', '−15.00', 'Sat 12 Apr 2025');
        $this->assertRowMatches($rows->eq(2), 'CCM LOIRE DIVATTE', '−20.00', 'Sat 12 Apr 2025');
    }

    public function testTransactionsToImportAreListedWithoutAccountInTheUrl(): void
    {
        // What the n26 upload form redirects to: the parser reads the account
        // from the statement, so no account is passed in the url.
        $crawler = $this->client->request(
            'GET',
            '/transaction/import/validate-transactions/n26?statements[]='.self::STATEMENT
        );

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('.new-count', '3');
        $this->assertSelectorTextContains('.page-subtitle', self::ACCOUNT_NAME);
        $this->assertSelectorTextContains('.expected-amount', '−69.30');
        $this->assertCount(3, $crawler->filter('tbody tr.item'));
    }

    public function testAccountsAreNotMixedWhenAStatementCoversSeveral(): void
    {
        $this->manager->persist((new Account())->setName('Dollar account')->setCurrency('USD'));
        $this->manager->flush();
        $this->mockParserApiResults([
            ...self::PARSER_API_RESULTS,
            ['account' => 'Dollar account', 'date' => '12/04/2025', 'label' => 'DOLLARS', 'value' => -7.0],
        ]);

        $crawler = $this->client->request('GET', '/transaction/import/validate-transactions/n26?statements[]='.self::STATEMENT);

        $this->assertResponseIsSuccessful();
        $getTexts = fn (string $selector) => $crawler->filter($selector)->each(
            fn (Crawler $node) => str_replace("\u{a0}", ' ', $node->text())
        );
        $this->assertSame([self::ACCOUNT_NAME, 'Dollar account'], $getTexts('h2'));
        $this->assertSame(['3', '1'], $getTexts('.new-count'));
        $this->assertSame(['−69.30 €', '−7.00 $'], $getTexts('.expected-amount'));
        $this->assertSame(['−69.30 €', '−7.00 $'], $getTexts('.section-heading .amount div'));
        $this->assertSame(['−34.30 €', '−15.00 €', '−20.00 €', '−7.00 $'], $getTexts('.item .amount'));
    }

    public function testAlreadyImportedTransactionsAreFlagged(): void
    {
        $this->createTransaction('OVH SAS', -34.3, '02/04/2025');

        $crawler = $this->client->request('GET', $this->getValidateTransactionsUrl());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-warning', '1 of these transactions already exists!');
        $this->assertSelectorTextSame('.new-count', '2');
        // The already imported transaction is part of the account balance: it is
        // not counted twice
        $this->assertSelectorTextContains('.expected-amount', '−69.30');
        $this->assertCount(1, $crawler->filter('tbody tr.existing-transaction'));
        $this->assertCount(2, $crawler->filter('tbody tr.new-transaction'));
    }

    public function testTransactionsAreSaved(): void
    {
        $this->client->request('POST', $this->getValidateTransactionsUrl());

        $this->assertResponseRedirects('/transaction/');

        $transactions = $this->findAccountTransactions();
        $this->assertCount(3, $transactions);
        $this->assertSame(
            [
                ['OVH SAS', -34.3, '02/04/2025', true],
                ['CAMPUS.COACH', -15.0, '12/04/2025', true],
                ['CCM LOIRE DIVATTE - Date de valeur 12.04.2025', -20.0, '12/04/2025', true],
            ],
            array_map(
                fn (Transaction $transaction) => [
                    $transaction->getLabel(),
                    $transaction->getAmount(),
                    $transaction->getCreatedAt()->format('d/m/Y'),
                    $transaction->getToSyncInElasticsearch(),
                ],
                $transactions
            )
        );
    }

    public function testTheCategoriesOfNewTransactionsAreShown(): void
    {
        $this->createRule('campus.coach', 'Running');
        $this->createTransaction('OVH SAS', -34.3, '02/04/2025');

        $crawler = $this->client->request('GET', $this->getValidateTransactionsUrl());

        $this->assertSelectorTextSame('.to-categorize-count', '1');
        $this->assertSame(
            ['', 'Running', 'To categorize'],
            $crawler->filter('.sub-category-cell')->each(fn (Crawler $cell) => $cell->text())
        );
        // Nothing is saved before the user validates
        $this->assertCount(1, $this->findAccountTransactions());
    }

    public function testSavedTransactionsAreCategorizedByTheRules(): void
    {
        $this->createRule('campus.coach', 'Running');

        $this->client->request('POST', $this->getValidateTransactionsUrl());
        $this->client->followRedirect();

        $this->assertSelectorTextSame('.alert-success', '3 transactions imported. 1 categorized by your rules.');
        $this->assertSame(
            [null, 'Running', null],
            array_map(
                fn (Transaction $transaction) => $transaction->getSubCategory()?->getNameEn(),
                $this->findAccountTransactions()
            )
        );
    }

    public function testOnlyNewTransactionsAreSavedWhenAsked(): void
    {
        $this->createTransaction('OVH SAS', -34.3, '02/04/2025');

        $this->client->request('POST', $this->getValidateTransactionsUrl(), [
            'saveOnlyNewTransactions' => 'true',
        ]);

        $this->assertResponseRedirects('/transaction/');

        // The already existing transaction has not been imported twice
        $this->assertCount(3, $this->findAccountTransactions());
    }

    public function testAllTransactionsAreSavedWhenDuplicatesAreAccepted(): void
    {
        $this->createTransaction('OVH SAS', -34.3, '02/04/2025');

        $this->client->request('POST', $this->getValidateTransactionsUrl());

        $this->assertResponseRedirects('/transaction/');

        // The already existing transaction has been imported a second time
        $this->assertCount(4, $this->findAccountTransactions());
    }

    public function testErrorIsDisplayedWhenNoTransactionIsFound(): void
    {
        $this->mockParserApiResults([]);

        $crawler = $this->client->request('GET', $this->getValidateTransactionsUrl());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains(
            '.alert-danger',
            'No transactions were found. Are you sure your file is a valid n26 account statement?'
        );
        $this->assertSelectorTextContains('.alert-info a', 'Go back to file upload');
        $this->assertSame(
            '/transaction/import/n26/upload',
            parse_url($crawler->filter('.alert-info a')->attr('href'), PHP_URL_PATH)
        );
    }

    public function testErrorIsDisplayedWhenTheAccountDoesNotExist(): void
    {
        $results = array_map(
            fn (array $result) => array_replace($result, ['account' => 'UNKNOWN ACCOUNT']),
            self::PARSER_API_RESULTS
        );
        $this->mockParserApiResults($results);

        // No account in the url: the n26 parser reads it from the statement
        $crawler = $this->client->request(
            'GET',
            '/transaction/import/validate-transactions/n26?statements[]='.self::STATEMENT
        );

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-danger', 'UNKNOWN ACCOUNT');
        $this->assertSelectorTextContains(
            '.alert-danger',
            'You need to create an account with this name or alias before importing transactions'
        );
        $this->assertSelectorTextContains('.alert-info a', 'Create an account now');
        $this->assertSame(
            '/account/new',
            parse_url($crawler->filter('.alert-info a')->attr('href'), PHP_URL_PATH)
        );
    }

    public function testSeveralStatementsAreImportedAtOnce(): void
    {
        $coffee = ['account' => self::ACCOUNT_NAME, 'date' => '30/04/2025', 'label' => 'COFFEE', 'value' => -2.0];
        $this->mockParserApiResultsByStatement([
            // Two coffees on the same day are two transactions
            'april.pdf' => [...self::PARSER_API_RESULTS, $coffee, $coffee],
            // The second statement starts with the last day of the first one
            'may.pdf' => [$coffee, $coffee, $coffee, ['date' => '02/05/2025', 'label' => 'OVH SAS', 'value' => -34.3] + $coffee],
            'photo.pdf' => [],
        ]);
        $url = '/transaction/import/validate-transactions/n26?statements[]=april.pdf&statements[]=may.pdf&statements[]=photo.pdf';

        $crawler = $this->client->request('GET', $url);

        $this->assertSelectorTextContains('.page-subtitle', '3 files');
        $this->assertSelectorTextSame('.new-count', '7');
        $this->assertSame(
            [
                'No transactions were found in: photo.pdf',
                '2 of these transactions are already imported, or in another of these files.',
            ],
            $crawler->filter('.alert-warning')->each(fn (Crawler $alert) => $alert->text())
        );
    }

    public function testTheTransactionsOfSeveralStatementsAreSaved(): void
    {
        $coffee = ['account' => self::ACCOUNT_NAME, 'date' => '30/04/2025', 'label' => 'COFFEE', 'value' => -2.0];
        $this->mockParserApiResultsByStatement(['april.pdf' => [$coffee, $coffee], 'may.pdf' => [$coffee]]);

        $this->client->request(
            'POST',
            '/transaction/import/validate-transactions/n26?statements[]=april.pdf&statements[]=may.pdf',
            ['saveOnlyNewTransactions' => 'true']
        );

        $this->assertResponseRedirects('/transaction/');
        $this->assertCount(2, $this->findAccountTransactions());
    }

    public function testAStatementThatCannotBeReadDoesNotBlockTheOthers(): void
    {
        $this->mockParserApiResultsByStatement(['april.pdf' => self::PARSER_API_RESULTS, 'photo.pdf' => null]);

        $this->client->request(
            'POST',
            '/transaction/import/validate-transactions/n26?statements[]=april.pdf&statements[]=photo.pdf'
        );
        $this->client->followRedirect();

        $this->assertCount(count(self::PARSER_API_RESULTS), $this->findAccountTransactions());
        $this->assertSelectorTextSame('.alert-warning', 'No transactions were found in: photo.pdf');
    }

    public function testAStatementThatFailsIsNotSavedWithoutBeingChecked(): void
    {
        $url = '/transaction/import/validate-transactions/n26?statements[]=april.pdf&statements[]=may.pdf';
        $may = ['account' => self::ACCOUNT_NAME, 'date' => '02/05/2025', 'label' => 'OVH SAS', 'value' => -34.3];

        // Keeps the mocked api from one request to the next
        $this->client->disableReboot();
        $this->mockParserApiResultsByStatement(['april.pdf' => self::PARSER_API_RESULTS, 'may.pdf' => 'timeout']);
        $form = $this->client->request('GET', $url)->selectButton('Save all transactions')->form();
        $this->assertSelectorTextSame('.alert-warning', 'No transactions were found in: may.pdf');

        // The file could be read now
        $this->mockParserApiResultsByStatement(['april.pdf' => self::PARSER_API_RESULTS, 'may.pdf' => [$may]]);
        $this->client->submit($form);

        $this->assertCount(count(self::PARSER_API_RESULTS), $this->findAccountTransactions());
    }

    public function testAStatementIsNeverReadOutsideOfItsDirectory(): void
    {
        $this->client->request(
            'GET',
            '/transaction/import/validate-transactions/n26?statements[]=../../etc/'.self::STATEMENT
        );

        // The mocked api checks the path it is called with
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('.new-count', '3');
    }

    public function testAnUnknownAccountIsNotFound(): void
    {
        $this->client->request(
            'POST',
            '/transaction/import/validate-transactions/n26?statements[]='.self::STATEMENT.'&account=00000000-0000-4000-8000-000000000000'
        );

        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * The url the upload form redirects to for parsers that do not extract the
     * account from the statement (the account is then part of the url).
     */
    private function getValidateTransactionsUrl(): string
    {
        return sprintf(
            '/transaction/import/validate-transactions/n26?statements[]=%s&account=%s',
            self::STATEMENT,
            $this->account->getId()
        );
    }

    /**
     * Make the account statement parser api return the given results,
     * instead of actually calling it over http.
     *
     * @param array<int, array<string, mixed>> $results
     */
    private function mockParserApiResults(array $results): void
    {
        $this->mockParserApiResultsByStatement([self::STATEMENT => $results]);
    }

    /**
     * @param array<string, array<int, array<string, mixed>>|'timeout'|null> $resultsByStatement null for a file that cannot be read
     */
    private function mockParserApiResultsByStatement(array $resultsByStatement): void
    {
        $mockHttpClient = static::getContainer()->get(MockHttpClient::class);
        $mockHttpClient->setResponseFactory(function (string $method, string $url) use ($resultsByStatement) {
            $this->assertSame('GET', $method);
            $statement = basename($url);
            $this->assertSame('http://account_statement_parser/n26?statement=/var/statements/'.$statement, $url);

            if (null === $resultsByStatement[$statement]) {
                return new MockResponse('', ['http_code' => 400]);
            }

            if ('timeout' === $resultsByStatement[$statement]) {
                throw new TimeoutException();
            }

            return new MockResponse(json_encode($resultsByStatement[$statement], JSON_THROW_ON_ERROR));
        });
    }

    /**
     * Accounts are looked up by name or alias, so any account already stored
     * with the statement account name would make the lookup ambiguous. Move
     * them out of the way (rolled back at the end of the test).
     */
    private function isolateStatementAccountName(): void
    {
        $accounts = $this->manager->getRepository(Account::class)
            ->createQueryBuilder('a')
            ->where('a.aliases LIKE :alias')
            ->orWhere('a.name = :name')
            ->setParameter('alias', '%'.self::ACCOUNT_NAME.'%')
            ->setParameter('name', self::ACCOUNT_NAME)
            ->getQuery()
            ->getResult()
        ;

        foreach ($accounts as $account) {
            $account
                ->setName(uniqid('Account renamed by test '))
                ->setAliases([])
            ;
        }

        $this->manager->flush();
    }

    private function createAccount(): Account
    {
        $this->isolateStatementAccountName();

        $account = (new Account())
            ->setName(self::ACCOUNT_NAME)
            ->setCurrency('EUR')
        ;

        $this->manager->persist($account);
        $this->manager->flush();

        return $account;
    }

    private function createRule(string $contains, string $subCategoryName): void
    {
        $topCategory = (new TopCategory())->setName('Sport')->setTransactionType(TransactionType::EXPENSES);
        $subCategory = (new SubCategory())->setName($subCategoryName)->setTopCategory($topCategory);
        $rule = (new SubCategoryTransactionRule())->setContains($contains)->setSubCategory($subCategory);

        $this->manager->persist($topCategory);
        $this->manager->persist($subCategory);
        $this->manager->persist($rule);
        $this->manager->flush();
    }

    private function createTransaction(string $label, float $amount, string $date): Transaction
    {
        $createdAt = \DateTime::createFromFormat('d/m/Y', $date);
        $this->assertNotFalse($createdAt, sprintf('The test date "%s" is not in the d/m/Y format.', $date));

        $transaction = (new Transaction())
            ->setLabel($label)
            ->setAmount($amount)
            ->setCreatedAt($createdAt->setTime(0, 0, 0))
            ->setAccount($this->account)
        ;

        $this->manager->persist($transaction);
        $this->manager->flush();

        return $transaction;
    }

    /**
     * @return Transaction[]
     */
    private function findAccountTransactions(): array
    {
        $accountId = $this->account->getId();
        $this->manager->clear();

        return $this->manager->getRepository(Transaction::class)->findBy(
            ['account' => $accountId],
            ['createdAt' => 'ASC', 'amount' => 'DESC']
        );
    }

    private function assertRowMatches(Crawler $row, string $label, string $amount, string $date): void
    {
        $cells = $row->filter('td');

        $this->assertStringContainsStringIgnoringCase($label, $cells->eq(0)->text());
        $this->assertSame($date, $cells->eq(1)->text());
        $this->assertSame(self::ACCOUNT_NAME, $cells->eq(2)->text());
        $this->assertStringContainsString($amount, $cells->eq(4)->text());
    }
}
