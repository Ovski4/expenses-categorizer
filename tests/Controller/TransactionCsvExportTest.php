<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Entity\SubCategory;
use App\Entity\TopCategory;
use App\Entity\Transaction;
use App\Entity\TransactionType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Downloading every transaction as a CSV file.
 */
class TransactionCsvExportTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function createTransaction(Account $account, string $label, float $amount, string $date): Transaction
    {
        $transaction = (new Transaction())
            ->setAccount($account)
            ->setLabel($label)
            ->setAmount($amount)
            ->setCreatedAt(new \DateTime($date));

        $this->manager->persist($transaction);

        return $transaction;
    }

    /**
     * @return array<int, array<int, string|null>>
     */
    private function downloadCsvRows(): array
    {
        $this->client->request('GET', '/transaction/export/csv');
        $this->assertResponseIsSuccessful();

        $lines = explode("\n", rtrim((string) $this->client->getResponse()->getContent(), "\n"));

        return array_map(fn (string $line) => str_getcsv($line, ',', '"', '\\'), $lines);
    }

    public function testTheResponseIsADatedCsvAttachment(): void
    {
        $this->client->request('GET', '/transaction/export/csv');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/csv');
        $this->assertResponseHeaderSame(
            'Content-Disposition',
            sprintf('attachment; filename="transactions_%s.csv"', date('Y-m-d'))
        );
    }

    public function testWithNoTransactionOnlyTheHeaderIsExported(): void
    {
        $rows = $this->downloadCsvRows();

        $this->assertSame([
            ['Id', 'Label', 'Currency', 'Account', 'Date', 'Amount', 'Transaction type', 'Top category', 'Sub category'],
        ], $rows);
    }

    public function testTransactionsAreExportedOldestFirst(): void
    {
        $account = (new Account())->setName('Joint account')->setCurrency('EUR');
        $this->manager->persist($account);
        $everyday = (new TopCategory())->setName('Everyday')->setTransactionType(TransactionType::EXPENSES);
        $this->manager->persist($everyday);
        $groceries = (new SubCategory())->setName('Groceries')->setTopCategory($everyday);
        $this->manager->persist($groceries);

        // Persisted newest first, to prove the export sorts by date.
        $payslip = $this->createTransaction($account, 'Payslip', 2400.0, '2025-04-28');
        // A label with a comma and quotes, the two characters that break a naive CSV.
        $biocoop = $this->createTransaction($account, 'Biocoop "Le Fenouil", Rennes', -42.1, '2025-04-02');
        $biocoop->setSubCategory($groceries);
        $this->manager->flush();

        $rows = $this->downloadCsvRows();

        $this->assertCount(3, $rows);

        $this->assertSame($biocoop->getId(), $rows[1][0]);
        $this->assertSame('Biocoop "Le Fenouil", Rennes', $rows[1][1]);
        $this->assertSame('EUR', $rows[1][2]);
        $this->assertSame('Joint account', $rows[1][3]);
        $this->assertStringStartsWith('2025-04-02T00:00:00', (string) $rows[1][4]);
        $this->assertSame(-42.1, (float) $rows[1][5]);
        $this->assertSame('Expenses', $rows[1][6]);
        // Not checked by position: the rows hold the sub category before the top
        // category, while the header announces them the other way round.
        $this->assertEqualsCanonicalizing(['Groceries', 'Everyday'], array_slice($rows[1], 7));

        $this->assertSame($payslip->getId(), $rows[2][0]);
        $this->assertSame('Payslip', $rows[2][1]);
        $this->assertSame('Revenues', $rows[2][6]);
        // An uncategorized transaction has no category columns at all.
        $this->assertCount(7, $rows[2]);
    }
}
