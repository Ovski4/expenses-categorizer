<?php

namespace App\Tests\Controller;

use App\Entity\BudgetLevel;
use App\Entity\SubCategory;
use App\Entity\TopCategory;
use App\Entity\TransactionType;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class CategoryControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $manager;

    public function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testCategoriesAreListed(): void
    {
        $this->client->request('GET', '/category/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Categories');
        $this->assertSelectorTextContains('h2', 'Expenses');
    }

    public function testTopCategoryCrud(): void
    {
        $this->client->request('GET', '/top/category/new');
        $this->client->submitForm('Save', [
            'top_category[nameEn]' => 'Hobbies',
            'top_category[nameFr]' => 'Hobbies (fr)',
            'top_category[transactionType]' => TransactionType::EXPENSES,
        ]);
        $this->assertResponseRedirects('/category/');
        $this->client->followRedirect();
        $this->assertAnySelectorTextContains('#main', 'Hobbies');

        $topCategory = $this->findTopCategory('Hobbies');
        $this->assertNotNull($topCategory);
        $this->client->request('GET', sprintf('/top/category/%s/edit', $topCategory->getId()));
        $this->client->submitForm('Save', ['top_category[nameEn]' => 'Leisure time']);
        $this->assertResponseRedirects('/category/');
        $this->assertNull($this->findTopCategory('Hobbies'));

        $this->client->request('GET', sprintf('/top/category/%s/edit', $topCategory->getId()));
        $this->client->submitForm('Delete this top category');
        $this->assertResponseRedirects('/category/');
        $this->assertNull($this->findTopCategory('Leisure time'));
    }

    public function testTopCategoriesAreUnique(): void
    {
        $this->createTopCategory('Hobbies');

        $this->client->request('GET', '/top/category/new');
        $this->client->submitForm('Save', [
            'top_category[nameEn]' => 'Hobbies',
            'top_category[nameFr]' => 'Hobbies (fr)',
            'top_category[transactionType]' => TransactionType::EXPENSES,
        ]);

        $this->assertStringContainsString('This value is already used.', $this->client->getCrawler()->filter('form')->text());
    }

    public function testFrenchNamesAreRequiredAndUnique(): void
    {
        $this->createTopCategory('Loisirs');

        foreach (['' => 'This value should not be blank.', 'Loisirs' => 'This value is already used.'] as $nameFr => $error) {
            $this->client->request('GET', '/top/category/new');
            $this->client->submitForm('Save', [
                'top_category[nameEn]' => 'Hobbies',
                'top_category[nameFr]' => $nameFr,
                'top_category[transactionType]' => TransactionType::EXPENSES,
            ]);

            $this->assertStringContainsString($error, $this->client->getCrawler()->filter('form')->text());
        }
    }

    public function testSubCategoryCrud(): void
    {
        $topCategory = $this->createTopCategory('Hobbies');

        $this->client->request('GET', '/sub/category/new');
        $this->client->submitForm('Save', [
            'sub_category[nameEn]' => 'Climbing',
            'sub_category[nameFr]' => 'Climbing (fr)',
            'sub_category[topCategory]' => (string) $topCategory->getId(),
            'sub_category[budgetLevel]' => 'essential',
        ]);
        $this->assertResponseRedirects('/category/');

        $subCategory = $this->findSubCategory('Climbing');
        $this->assertNotNull($subCategory);
        $this->assertSame('Hobbies', $subCategory->getTopCategory()->getName());
        $this->assertSame(BudgetLevel::Essential, $subCategory->getBudgetLevel());
        $this->client->followRedirect();
        $this->assertSelectorTextSame('#categories .budget-level', 'Essential');

        $this->client->request('GET', sprintf('/sub/category/%s/edit', $subCategory->getId()));
        $this->client->submitForm('Save', ['sub_category[nameEn]' => 'Bouldering']);
        $this->assertResponseRedirects('/category/');
        $this->assertNotNull($this->findSubCategory('Bouldering'));

        $this->client->request('GET', sprintf('/sub/category/%s/edit', $subCategory->getId()));
        $this->client->submitForm('Delete this sub category');
        $this->assertResponseRedirects('/category/');
        $this->assertNull($this->findSubCategory('Bouldering'));
    }

    public function testTheBudgetLevelIsRequired(): void
    {
        $this->submitLevel($this->createTopCategory('Hobbies'), '');

        $this->assertStringContainsString('This value should not be null.', $this->client->getCrawler()->filter('form')->text());
    }

    #[TestWith([TransactionType::EXPENSES, 'fixed', true])]
    #[TestWith([TransactionType::EXPENSES, 'optional', true])]
    #[TestWith([TransactionType::EXPENSES, 'variable', false])]
    #[TestWith([TransactionType::REVENUES, 'fixed', true])]
    #[TestWith([TransactionType::REVENUES, 'variable', true])]
    #[TestWith([TransactionType::REVENUES, 'essential', false])]
    public function testExpensesAndRevenuesHaveTheirOwnLevels(string $transactionType, string $level, bool $isAllowed): void
    {
        $this->submitLevel($this->createTopCategory('Hobbies', $transactionType), $level);

        if ($isAllowed) {
            $this->assertResponseRedirects('/category/');
        } else {
            $this->assertSelectorTextContains('form', 'A revenue is fixed or variable.');
        }
    }

    public function testLevelsStayLogicalWhenTheTransactionTypeChanges(): void
    {
        $topCategory = $this->createTopCategory('Hobbies');
        $this->manager->persist((new SubCategory())->setName('Climbing')->setTopCategory($topCategory)->setBudgetLevel(BudgetLevel::Essential));
        $this->manager->persist((new SubCategory())->setName('Club')->setTopCategory($topCategory)->setBudgetLevel(BudgetLevel::Fixed));
        $this->manager->flush();
        $this->manager->clear();

        $this->client->request('GET', sprintf('/top/category/%s/edit', $topCategory->getId()));
        $this->client->submitForm('Save', ['top_category[transactionType]' => TransactionType::REVENUES]);

        $this->assertSame(BudgetLevel::Variable, $this->findSubCategory('Climbing')->getBudgetLevel());
        $this->assertSame(BudgetLevel::Fixed, $this->findSubCategory('Club')->getBudgetLevel());
    }

    private function submitLevel(TopCategory $topCategory, string $level): void
    {
        $this->client->request('GET', '/sub/category/new');
        $this->client->submitForm('Save', [
            'sub_category[nameEn]' => 'Climbing',
            'sub_category[nameFr]' => 'Escalade',
            'sub_category[topCategory]' => (string) $topCategory->getId(),
            'sub_category[budgetLevel]' => $level,
        ]);
    }

    public function testATopCategoryInUseCannotBeDeleted(): void
    {
        $topCategory = $this->createTopCategory('Hobbies');
        $this->manager->persist((new SubCategory())->setName('Climbing')->setTopCategory($topCategory));
        $this->manager->flush();
        $url = sprintf('/top/category/%s/edit', $topCategory->getId());

        $this->client->request('GET', $url);
        $this->client->submitForm('Delete this top category', [], 'POST', ['HTTP_REFERER' => $url]);

        $this->assertResponseRedirects($url);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('#main', 'This top category cannot be deleted while sub categories belong to it.');
    }

    private function createTopCategory(string $name, string $type = TransactionType::EXPENSES): TopCategory
    {
        $topCategory = (new TopCategory())->setName($name)->setTransactionType($type);
        $this->manager->persist($topCategory);
        $this->manager->flush();

        return $topCategory;
    }

    private function findTopCategory(string $name): ?TopCategory
    {
        return $this->getFreshManager()->getRepository(TopCategory::class)->findOneBy(['nameEn' => $name]);
    }

    private function findSubCategory(string $name): ?SubCategory
    {
        return $this->getFreshManager()->getRepository(SubCategory::class)->findOneBy(['nameEn' => $name]);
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
