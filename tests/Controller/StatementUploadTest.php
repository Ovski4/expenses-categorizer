<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Services\StatementUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Uploading a statement, before its transactions are checked.
 */
class StatementUploadTest extends WebTestCase
{
    private KernelBrowser $client;

    private string $directory;

    public function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->directory = sys_get_temp_dir().'/'.uniqid('statements');
        (new Filesystem())->mkdir($this->directory.'/uploaded');

        // Services set in the container are lost when the kernel reboots between two requests
        $this->client->disableReboot();
        static::getContainer()->set(
            StatementUploader::class,
            new StatementUploader(new ParameterBag(['app.statements_dir' => $this->directory.'/uploaded']))
        );
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);

        parent::tearDown();
    }

    public function testAPdfStatementIsUploaded(): void
    {
        $this->upload('/transaction/import/n26/upload', 'Relevé été.pdf', "%PDF-1.4\n%%EOF\n");

        $url = (string) $this->client->getResponse()->headers->get('Location');
        $this->assertMatchesRegularExpression('#^/transaction/import/validate-transactions/n26/releveete-\w+\.pdf$#', $url);
        $this->assertFileExists($this->directory.'/uploaded/'.basename($url));
    }

    public function testACsvStatementIsUploadedForAnAccount(): void
    {
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        $credit = (new Account())->setName('My credit card')->setCurrency('CAD');
        $manager->persist((new Account())->setName('Another one')->setCurrency('CAD'));
        $manager->persist($credit);
        $manager->flush();

        $this->upload('/transaction/import/nbc-credit/upload', 'statement.csv', "Date,Amount\n2025-04-02,12\n", [
            'file_to_parse[account]' => (string) $credit->getId(),
        ]);

        $this->assertStringEndsWith('?account='.$credit->getId(), (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testTheWrongTypeOfFileIsRejected(): void
    {
        $this->upload('/transaction/import/n26/upload', 'statement.pdf', 'Just some text');

        $this->assertStringContainsString(
            'Please upload a valid PDF document',
            $this->client->getCrawler()->filter('.upload-form')->text()
        );
    }

    public function testAnUnknownSourceIsNotFound(): void
    {
        $this->client->request('GET', '/transaction/import/unknown/upload');

        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * @param array<string, string> $values
     */
    private function upload(string $url, string $filename, string $content, array $values = []): void
    {
        file_put_contents($this->directory.'/'.$filename, $content);

        $this->client->request('GET', $url);
        $this->client->submitForm('Import', $values + ['file_to_parse[statement]' => $this->directory.'/'.$filename]);
    }
}
