<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Services\StatementUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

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

        $statements = $this->getUploadedStatements();
        $this->assertCount(1, $statements);
        $this->assertMatchesRegularExpression('#^releveete-\w+\.pdf$#', $statements[0]);
        $this->assertSame('releveete.pdf', StatementUploader::getOriginalName($statements[0]));
        $this->assertFileExists($this->directory.'/uploaded/'.$statements[0]);
    }

    public function testSeveralStatementsAreUploadedAtOnce(): void
    {
        $this->uploadSeveral(['november', 'december']);

        $this->assertSame(
            ['november.pdf', 'december.pdf'],
            array_map(StatementUploader::getOriginalName(...), $this->getUploadedStatements())
        );
    }

    public function testTooManyStatementsAreRejected(): void
    {
        $this->uploadSeveral(array_map(strval(...), range(1, 21)));

        $this->assertSelectorTextContains('.upload-form', 'You can import up to 20 files at once.');
    }

    public function testAFileIsRequired(): void
    {
        $this->client->request('GET', '/transaction/import/n26/upload');
        $this->client->submitForm('Import');

        $this->assertSelectorTextContains('.upload-form', 'This value should not be blank.');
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

        $this->assertStringEndsWith('&account='.$credit->getId(), (string) $this->client->getResponse()->headers->get('Location'));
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
     * @param string[] $names
     */
    private function uploadSeveral(array $names): void
    {
        $files = array_map(function (string $name) {
            $path = $this->directory.'/'.$name.'.pdf';
            file_put_contents($path, "%PDF-1.4\n%%EOF\n");

            return new UploadedFile($path, $name.'.pdf', test: true);
        }, $names);

        $token = $this->client->request('GET', '/transaction/import/n26/upload')
            ->filter('[name="file_to_parse[_token]"]')->attr('value');
        $this->client->request(
            'POST',
            '/transaction/import/n26/upload',
            ['file_to_parse' => ['_token' => $token]],
            ['file_to_parse' => ['statements' => $files]]
        );
    }

    /**
     * @return string[]
     */
    private function getUploadedStatements(): array
    {
        $url = (string) $this->client->getResponse()->headers->get('Location');
        $this->assertStringStartsWith('/transaction/import/validate-transactions/n26?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertIsArray($query['statements']);

        return array_map(strval(...), array_values($query['statements']));
    }

    /**
     * @param array<string, string> $values
     */
    private function upload(string $url, string $filename, string $content, array $values = []): void
    {
        file_put_contents($this->directory.'/'.$filename, $content);

        $this->client->request('GET', $url);
        $this->client->submitForm('Import', $values + ['file_to_parse[statements][0]' => $this->directory.'/'.$filename]);
    }
}
