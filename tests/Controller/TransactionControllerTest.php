<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Entity\SubCategory;
use App\Entity\Tag;
use App\Entity\TopCategory;
use App\Entity\Transaction;
use App\Entity\TransactionType;
use App\Services\ElasticsearchClientFactory;
use Doctrine\ORM\EntityManagerInterface;
use Elasticsearch\Client;
use Elasticsearch\Common\Exceptions\Missing404Exception;
use Elasticsearch\Common\Exceptions\NoNodesAvailableException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Creating, editing and deleting a transaction.
 * Deleted transactions are also removed from Elasticsearch, replaced here by a fake client.
 */
class TransactionControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $manager;

    private Account $account;

    private SubCategory $subCategory;

    public function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);

        $this->account = (new Account())->setName('Main')->setCurrency('EUR');
        $topCategory = (new TopCategory())->setName('Hobbies')->setTransactionType(TransactionType::EXPENSES);
        $this->subCategory = (new SubCategory())->setName('Climbing')->setTopCategory($topCategory);
        $this->manager->persist($this->account);
        $this->manager->persist($topCategory);
        $this->manager->persist($this->subCategory);
        $this->manager->flush();
    }

    public function testATransactionIsCreated(): void
    {
        $this->client->request('GET', '/transaction/new');
        $this->client->submitForm('Save', [
            'transaction[label]' => 'Climb up',
            'transaction[amount]' => '-12.5',
            'transaction[createdAt]' => '2025-04-02',
            'transaction[account]' => (string) $this->account->getId(),
            'transaction[subCategory]' => (string) $this->subCategory->getId(),
        ]);

        $this->assertResponseRedirects('/transaction/');
        $transaction = $this->findTransaction('Climb up');
        $this->assertNotNull($transaction);
        $this->assertSame(-12.5, $transaction->getAmount());
        $this->assertSame('2025-04-02', $transaction->getCreatedAt()->format('Y-m-d'));
        $this->assertSame('Climbing', $transaction->getSubCategory()->getName());
        $this->assertTrue($transaction->isCategorizedManually());
    }

    public function testATransactionIsEdited(): void
    {
        $tag = (new Tag())->setName('Holidays');
        $this->manager->persist($tag);
        $transaction = $this->createTransaction();

        $crawler = $this->client->request('GET', $this->getEditUrl($transaction));
        $form = $crawler->selectButton('Save')->form();
        $values = $form->getPhpValues();
        $this->assertSame('2025-04-02', $values['transaction']['createdAt']);
        $values['transaction']['label'] = 'Boulder';
        $values['transaction']['subCategory'] = (string) $this->subCategory->getId();
        $values['transaction']['tags'] = [(string) $tag->getId()];
        $this->client->request('POST', $form->getUri(), $values);

        $this->assertResponseRedirects('/transaction/');
        $transaction = $this->findTransaction('Boulder');
        $this->assertNotNull($transaction);
        $this->assertTrue($transaction->isCategorizedManually());
        $this->assertSame(['Holidays'], $transaction->getTags()->map(fn (Tag $tag) => $tag->getName())->toArray());

        $this->client->request('GET', $this->getEditUrl($transaction));
        $this->client->submitForm('Save', ['transaction[subCategory]' => '']);
        $this->assertFalse($this->findTransaction('Boulder')?->isCategorizedManually());
    }

    public function testAnExpenseCannotHaveAPositiveAmount(): void
    {
        $this->client->request('GET', '/transaction/new');
        $this->client->submitForm('Save', [
            'transaction[label]' => 'Climb up',
            'transaction[amount]' => '12.5',
            'transaction[createdAt]' => '2025-04-02',
            'transaction[account]' => (string) $this->account->getId(),
            'transaction[subCategory]' => (string) $this->subCategory->getId(),
        ]);

        $this->assertStringContainsString('The value of the transaction amount (positive) and the selected sub category (a expenses category) does not make sense.', $this->client->getCrawler()->filter('.form-panel')->text());
        $this->assertNull($this->findTransaction('Climb up'));
    }

    public function testATransactionIsDeletedEvenIfItWasNeverExported(): void
    {
        $transaction = $this->createTransaction();
        $this->client->request('GET', $this->getEditUrl($transaction));

        $this->mockElasticsearchDeletion(new Missing404Exception());
        $this->client->submitForm('Delete this transaction');

        $this->assertResponseRedirects('/transaction/');
        $this->assertNull($this->findTransaction('Climb up'));
    }

    public function testATransactionIsKeptWhenElasticsearchIsDown(): void
    {
        $transaction = $this->createTransaction();
        $url = $this->getEditUrl($transaction);
        $this->client->request('GET', $url);

        $this->mockElasticsearchDeletion(new NoNodesAvailableException());
        $this->client->submitForm('Delete this transaction', [], 'POST', ['HTTP_REFERER' => $url]);

        $this->assertResponseRedirects($url);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('#main', 'We tried to delete this transaction in elasticsearch but could not reach it');
        $this->assertNotNull($this->findTransaction('Climb up'));
    }

    private function mockElasticsearchDeletion(\Exception $exception): void
    {
        // Services set in the container are lost when the kernel reboots between two requests
        $this->client->disableReboot();
        $elasticsearch = $this->createStub(Client::class);
        $elasticsearch->method('delete')->willThrowException($exception);
        $clientFactory = $this->createStub(ElasticsearchClientFactory::class);
        $clientFactory->method('create')->willReturn($elasticsearch);
        static::getContainer()->set(ElasticsearchClientFactory::class, $clientFactory);
    }

    private function createTransaction(): Transaction
    {
        $transaction = (new Transaction())
            ->setAccount($this->account)
            ->setLabel('Climb up')
            ->setAmount(-12.5)
            ->setCreatedAt(new \DateTime('2025-04-02'));
        $this->manager->persist($transaction);
        $this->manager->flush();

        return $transaction;
    }

    private function getEditUrl(Transaction $transaction): string
    {
        return sprintf('/transaction/%s/edit', $transaction->getId());
    }

    private function findTransaction(string $label): ?Transaction
    {
        return $this->getFreshManager()->getRepository(Transaction::class)->findOneBy(['label' => $label]);
    }

    /**
     * Each request has its own manager: read what was saved, not what a previous one remembers.
     */
    private function getFreshManager(): EntityManagerInterface
    {
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        $manager->clear();

        return $manager;
    }
}
