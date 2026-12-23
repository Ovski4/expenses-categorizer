<?php

namespace App\Tests\Controller;

use App\Entity\Operator;
use App\Entity\SubCategory;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\TopCategory;
use App\Entity\TransactionType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class SubCategoryTransactionRuleListTest extends WebTestCase
{
    public function testSubCategoriesWithTheSameNameAreToldApart(): void
    {
        $client = static::createClient();
        $manager = static::getContainer()->get(EntityManagerInterface::class);

        foreach ([TransactionType::EXPENSES, TransactionType::REVENUES] as $type) {
            $topCategory = (new TopCategory())->setName('Moves')->setTransactionType($type);
            $subCategory = (new SubCategory())->setName('Moves')->setTopCategory($topCategory);
            $rule = (new SubCategoryTransactionRule())
                ->setSubCategory($subCategory)
                ->setContains('Label of '.$type)
                ->setOperator(Operator::GREATER_THAN_OR_EQUAL)
                ->setAmount(5)
            ;
            $manager->persist($topCategory);
            $manager->persist($subCategory);
            $manager->persist($rule);
        }
        $manager->flush();

        $crawler = $client->request('GET', '/sub/category/transaction/rule/');

        $this->assertResponseIsSuccessful();
        $details = $crawler->filter('.section-detail')->each(fn ($node) => $node->text());
        $this->assertContains('Moves (expenses), 1 rule', $details);
        $this->assertContains('Moves (revenues), 1 rule', $details);
        $this->assertSelectorTextContains('.rule', '≥ 5.00');
    }
}
