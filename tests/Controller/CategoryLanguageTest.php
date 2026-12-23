<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Entity\SubCategory;
use App\Entity\TopCategory;
use App\Entity\Transaction;
use App\Entity\TransactionType;
use App\Services\LocaleSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

class CategoryLanguageTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $manager;

    private TopCategory $topCategory;

    private Transaction $transaction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);

        // Sorted differently in each language
        $this->topCategory = (new TopCategory())->setNameEn('Test food')->setNameFr('Test nourriture')->setTransactionType(TransactionType::EXPENSES);
        $bakery = (new SubCategory())->setNameEn('Test bakery')->setNameFr('Test pain')->setTopCategory($this->topCategory);
        $iceCreams = (new SubCategory())->setNameEn('Test ice creams')->setNameFr('Test glaces')->setTopCategory($this->topCategory);
        $account = (new Account())->setName('Test account')->setCurrency('EUR');
        $this->transaction = (new Transaction())
            ->setAccount($account)
            ->setLabel('Two baguettes')
            ->setAmount(-2.4)
            ->setCreatedAt(new \DateTime('2025-04-02'))
            ->setSubCategory($bakery);

        foreach ([$this->topCategory, $bakery, $iceCreams, $account, $this->transaction] as $entity) {
            $this->manager->persist($entity);
        }

        $this->manager->flush();

        // The first request shares this manager: let it read the categories from the database
        $this->manager->clear();
        $this->transaction = $this->manager->find(Transaction::class, $this->transaction->getId());
        $this->topCategory = $this->transaction->getSubCategory()->getTopCategory();
    }

    private function useFrench(): void
    {
        $this->client->getCookieJar()->set(new Cookie(LocaleSubscriber::COOKIE, 'fr'));
    }

    /**
     * @return string[] the options of the sub category select of a new rule, of this test only
     */
    private function getSubCategoryOptions(): array
    {
        $options = $this->client->request('GET', '/sub/category/transaction/rule/new')
            ->filter('option')
            ->each(fn ($option) => $option->text());

        return array_values(array_filter($options, fn (string $option) => str_starts_with($option, 'Test ')));
    }

    public function testTheLanguageIsPickedInTheMenu(): void
    {
        $this->client->request('GET', '/category/');
        $this->assertSelectorTextContains('h1', 'Categories');
        $this->assertSelectorTextContains('#main', 'Test bakery');

        $this->client->clickLink('Français');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('h1', 'Catégories');
        $this->assertSelectorTextContains('#main', 'Test pain');
        $this->assertSelectorTextNotContains('#main', 'Test bakery');
        $this->assertSelectorTextSame('.languages [aria-current]', 'Français');

        $this->client->clickLink('English');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('#main', 'Test bakery');
    }

    public function testAnUnknownLanguageIsIgnored(): void
    {
        $this->client->getCookieJar()->set(new Cookie(LocaleSubscriber::COOKIE, 'de'));
        $this->client->request('GET', '/category/');

        $this->assertSelectorTextContains('h1', 'Categories');
    }

    public function testAnUnknownLanguageCannotBePicked(): void
    {
        $this->client->request('GET', '/language/de');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testSubCategoriesAreSortedInTheLanguageOfTheUser(): void
    {
        $this->assertSame(['Test bakery', 'Test ice creams'], $this->getSubCategoryOptions());

        $this->useFrench();
        $this->assertSame(['Test glaces', 'Test pain'], $this->getSubCategoryOptions());
    }

    public function testGraphsAreInTheLanguageOfTheUser(): void
    {
        $this->useFrench();
        $this->client->request('GET', '/graph/month');

        $this->assertSelectorTextContains('.expenses', 'Test nourriture');
    }

    public function testTheCsvIsInTheLanguageOfTheUser(): void
    {
        $this->client->request('GET', '/transaction/export/csv');
        $this->assertStringContainsString('Test bakery', (string) $this->client->getResponse()->getContent());

        $this->useFrench();
        $this->client->request('GET', '/transaction/export/csv');
        $this->assertStringContainsString('Test pain', (string) $this->client->getResponse()->getContent());
    }

    public function testElasticsearchIsAlwaysInEnglish(): void
    {
        $locale = \Locale::getDefault();
        \Locale::setDefault('fr');

        try {
            $document = $this->transaction->toElasticsearchDocument();
        } finally {
            \Locale::setDefault($locale);
        }

        $this->assertSame('Test bakery', $document['sub_category']);
        $this->assertSame('Test food', $document['top_category']);
    }

    public function testOnlyEnglishNamesAreSyncedAgain(): void
    {
        $this->transaction->setToSyncInElasticsearch(false);
        $this->manager->flush();

        $this->topCategory->setNameFr('Test alimentation')->setExcludedFromGraphs(true);
        $this->manager->flush();
        $this->assertFalse($this->isToSync());

        $this->topCategory->setNameEn('Test groceries');
        $this->manager->flush();
        $this->assertTrue($this->isToSync());
    }

    private function isToSync(): bool
    {
        $this->manager->refresh($this->transaction);

        return (bool) $this->transaction->getToSyncInElasticsearch();
    }
}
