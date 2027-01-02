<?php

namespace App\Tests\Controller;

use App\Entity\SubCategory;
use App\Entity\TopCategory;
use App\Entity\TransactionType;
use Doctrine\ORM\EntityManagerInterface;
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
            'sub_category[fixed]' => '1',
            'sub_category[essential]' => '0',
        ]);
        $this->assertResponseRedirects('/category/');

        $subCategory = $this->findSubCategory('Climbing');
        $this->assertNotNull($subCategory);
        $this->assertSame('Hobbies', $subCategory->getTopCategory()->getName());
        $this->assertTrue($subCategory->isFixed());
        $this->assertFalse($subCategory->isEssential());
        $this->client->followRedirect();
        $this->assertSelectorTextSame('#categories .budget-type', 'Fixed · Optional');

        $this->client->request('GET', sprintf('/sub/category/%s/edit', $subCategory->getId()));
        $this->client->submitForm('Save', ['sub_category[nameEn]' => 'Bouldering']);
        $this->assertResponseRedirects('/category/');
        $this->assertNotNull($this->findSubCategory('Bouldering'));

        $this->client->request('GET', sprintf('/sub/category/%s/edit', $subCategory->getId()));
        $this->client->submitForm('Delete this sub category');
        $this->assertResponseRedirects('/category/');
        $this->assertNull($this->findSubCategory('Bouldering'));
    }

    public function testSubCategoriesAreVariableAndOptionalByDefault(): void
    {
        $form = $this->client->request('GET', '/sub/category/new')->selectButton('Save')->form();

        $values = $form->getPhpValues();
        $this->assertSame('0', $values['sub_category']['fixed']);
        $this->assertSame('0', $values['sub_category']['essential']);

        unset($values['sub_category']['fixed'], $values['sub_category']['essential']);
        $values['sub_category'] = ['nameEn' => 'Climbing', 'nameFr' => 'Escalade', 'topCategory' => $this->createTopCategory('Hobbies')->getId()] + $values['sub_category'];
        $this->client->request('POST', $form->getUri(), $values);

        $this->assertResponseRedirects('/category/');
        $this->assertFalse($this->findSubCategory('Climbing')->isFixed());
        $this->assertFalse($this->findSubCategory('Climbing')->isEssential());
    }

    public function testRevenuesAreNeitherEssentialNorOptional(): void
    {
        $topCategory = $this->createTopCategory('Work', TransactionType::REVENUES);
        $this->manager->persist((new SubCategory())->setName('Wages')->setTopCategory($topCategory)->setFixed(true));
        $this->manager->flush();
        $this->manager->clear();

        $this->client->request('GET', '/category/');

        $this->assertSelectorTextSame('#categories .budget-type', 'Fixed');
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
