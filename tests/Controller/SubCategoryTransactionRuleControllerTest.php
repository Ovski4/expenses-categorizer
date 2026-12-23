<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Entity\Operator;
use App\Entity\SubCategory;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\TopCategory;
use App\Entity\Transaction;
use App\Entity\TransactionType;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class SubCategoryTransactionRuleControllerTest extends WebTestCase
{
    private const LIST_URL = '/sub/category/transaction/rule/';

    private KernelBrowser $client;

    private EntityManagerInterface $manager;

    private SubCategory $subCategory;

    public function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);

        $topCategory = (new TopCategory())->setName('Hobbies')->setTransactionType(TransactionType::EXPENSES);
        $this->subCategory = (new SubCategory())->setName('Climbing')->setTopCategory($topCategory);
        $this->manager->persist($topCategory);
        $this->manager->persist($this->subCategory);
        $this->manager->flush();
    }

    public function testRuleCrud(): void
    {
        $this->client->request('GET', self::LIST_URL.'new', [], [], ['HTTP_REFERER' => 'http://localhost'.self::LIST_URL]);
        $this->client->submitForm('Save', [
            'sub_category_transaction_rule[contains]' => 'climb up',
            'sub_category_transaction_rule[subCategory]' => (string) $this->subCategory->getId(),
            'sub_category_transaction_rule[amount]' => '-12.5',
            'sub_category_transaction_rule[operator]' => Operator::EQUALS,
            'sub_category_transaction_rule[priority]' => '3',
        ]);
        $this->assertResponseRedirects(self::LIST_URL);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('#main', 'climb up');

        $rule = $this->findRule('climb up');
        $this->assertNotNull($rule);
        $this->assertSame(-12.5, $rule->getAmount());
        $this->assertSame(Operator::EQUALS, $rule->getOperator());
        $this->assertSame(3, $rule->getPriority());

        $this->client->request('GET', self::LIST_URL.$rule->getId().'/edit');
        $this->client->submitForm('Save', ['sub_category_transaction_rule[contains]' => 'boulder']);
        $this->assertResponseRedirects(self::LIST_URL);
        $this->assertNotNull($this->findRule('boulder'));

        $this->client->request('GET', self::LIST_URL.$rule->getId().'/edit');
        $this->client->submitForm('Delete this rule');
        $this->assertResponseRedirects(self::LIST_URL);
        $this->assertNull($this->findRule('boulder'));
    }

    public function testARuleCanBeCreatedFromATransaction(): void
    {
        $account = (new Account())->setName('Main')->setCurrency('EUR');
        $transaction = (new Transaction())
            ->setAccount($account)
            ->setLabel('CLIMB UP PARIS')
            ->setAmount(-12.5)
            ->setCreatedAt(new \DateTime('2025-04-02'));
        $this->manager->persist($account);
        $this->manager->persist($transaction);
        $this->manager->flush();

        $crawler = $this->client->request(
            'GET',
            self::LIST_URL.'new?transaction='.$transaction->getId(),
            [],
            [],
            ['HTTP_REFERER' => 'http://localhost/transaction/?page=2']
        );
        $form = $crawler->selectButton('Save')->form();
        $this->assertSame('CLIMB UP PARIS', $form->getValues()['sub_category_transaction_rule[contains]']);

        // The previous page is still known after an error
        $form = $this->client->submit($form, ['sub_category_transaction_rule[amount]' => '-10'])->selectButton('Save')->form();

        $this->client->submit($form, [
            'sub_category_transaction_rule[amount]' => '',
            'sub_category_transaction_rule[subCategory]' => (string) $this->subCategory->getId(),
        ]);

        // Back to the list the transaction was found in
        $this->assertResponseRedirects('http://localhost/transaction/?page=2');
        $this->assertSame(0, $this->findRule('CLIMB UP PARIS')?->getPriority());
    }

    public function testARuleCanHaveAnAmountOfZeroAndNoPreviousPage(): void
    {
        $this->client->request('GET', self::LIST_URL.'new');
        $this->client->submitForm('Save', [
            'sub_category_transaction_rule[contains]' => 'climb up',
            'sub_category_transaction_rule[subCategory]' => (string) $this->subCategory->getId(),
            'sub_category_transaction_rule[amount]' => '0',
            'sub_category_transaction_rule[operator]' => Operator::LOWER_THAN_OR_EQUAL,
        ]);

        $this->assertResponseRedirects(self::LIST_URL);
        $this->assertSame(0.0, $this->findRule('climb up')?->getAmount());
    }

    #[DataProvider('invalidAmountProvider')]
    public function testInvalidAmountsAreRejected(string $amount, string $operator, string $error): void
    {
        $this->client->request('GET', self::LIST_URL.'new');
        $this->client->submitForm('Save', [
            'sub_category_transaction_rule[contains]' => 'climb up',
            'sub_category_transaction_rule[subCategory]' => (string) $this->subCategory->getId(),
            'sub_category_transaction_rule[amount]' => $amount,
            'sub_category_transaction_rule[operator]' => $operator,
        ]);

        $this->assertStringContainsString($error, $this->client->getCrawler()->filter('.form-panel')->text());
        $this->assertNull($this->findRule('climb up'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidAmountProvider(): iterable
    {
        yield 'no operator' => ['-10', '', 'A rule must have both operator and amount set or none.'];
        yield 'no amount' => ['', Operator::EQUALS, 'A rule must have both operator and amount set or none.'];
        yield 'positive expense' => ['10', Operator::EQUALS, 'The value of the amount (positive) and the selected sub category (a expenses category) does not make sense.'];
    }

    private function findRule(string $contains): ?SubCategoryTransactionRule
    {
        return $this->getFreshManager()->getRepository(SubCategoryTransactionRule::class)->findOneBy(['contains' => $contains]);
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
