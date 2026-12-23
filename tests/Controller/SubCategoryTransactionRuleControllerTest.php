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
        $transaction = $this->createTransaction('CLIMB UP PARIS', -12.5)->setAccount($account);
        $this->manager->persist($account);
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

    public function testTheSubCategoryOfTheTransactionIsFilledIn(): void
    {
        $transaction = $this->createTransaction('CLIMB UP PARIS', -12.5)->setSubCategory($this->subCategory);
        $this->manager->flush();

        $crawler = $this->client->request('GET', self::LIST_URL.'new?transaction='.$transaction->getId());

        $values = $crawler->selectButton('Save')->form()->getValues();
        $this->assertSame('CLIMB UP PARIS', $values['sub_category_transaction_rule[contains]']);
        $this->assertSame((string) $this->subCategory->getId(), $values['sub_category_transaction_rule[subCategory]']);
    }

    public function testMatchingTransactionsArePreviewed(): void
    {
        $this->createTransaction('CLIMB UP PARIS', -12.5);
        $this->createTransaction('Climb Up Lyon', -8);
        $this->createTransaction('CLIMB UP REFUND', 8);
        $this->createTransaction('BIOCOOP', -40)->setSubCategory($this->subCategory)->setCategorizedManually(true);
        $this->manager->flush();

        $this->assertSame('Matches 3 transactions', $this->preview(['contains' => 'climb up']));
        $this->assertSelectorTextContains('.expenses', 'Climb up paris');
        $this->assertSelectorTextContains('.expenses', 'To categorize');

        // Only expenses can be in this sub category
        $expenses = ['contains' => 'climb up', 'subCategory' => (string) $this->subCategory->getId()];
        $this->assertSame('Matches 2 transactions', $this->preview($expenses));
        $this->assertSame(
            'Matches 1 transaction',
            $this->preview($expenses + ['amount' => '-10', 'operator' => Operator::LOWER_THAN_OR_EQUAL])
        );

        $this->assertSame('Matches 1 transaction', $this->preview(['contains' => 'biocoop']));
        $this->assertSelectorTextContains('.preview-help', '1 that you categorized yourself.');

        $this->assertSame('Matches no transaction yet', $this->preview(['contains' => 'nothing like this']));
        $this->assertNull($this->preview(['contains' => ' ']));

        // The amount is not complete yet
        $this->assertNull($this->preview($expenses + ['amount' => '-10']));
        $this->assertNull($this->preview($expenses + ['amount' => 'ten']));
    }

    public function testASavedRuleIsAppliedAtOnce(): void
    {
        $otherSubCategory = (new SubCategory())->setName('Travel')->setTopCategory($this->subCategory->getTopCategory());
        $this->manager->persist($otherSubCategory);
        $this->manager->persist(
            (new SubCategoryTransactionRule())->setContains('lyon')->setSubCategory($otherSubCategory)->setPriority(5)
        );
        $this->createTransaction('CLIMB UP PARIS', -12.5);
        $this->createTransaction('CLIMB UP LYON', -8);
        $this->createTransaction('CLIMB UP BY HAND', -9)->setSubCategory($otherSubCategory)->setCategorizedManually(true);
        $this->createTransaction('BLOCK OUT', -10);
        $this->manager->flush();

        $this->preview(['contains' => 'climb up', 'subCategory' => (string) $this->subCategory->getId()]);
        $this->assertSelectorTextContains('.preview-help', '1 that follows a rule with a higher priority: lyon → Travel.');

        $this->client->request('GET', self::LIST_URL.'new');
        $this->client->submitForm('Save', [
            'sub_category_transaction_rule[contains]' => 'climb up',
            'sub_category_transaction_rule[subCategory]' => (string) $this->subCategory->getId(),
        ]);
        $this->client->followRedirect();

        $this->assertSelectorTextSame('.alert-success', 'Rule saved, 1 transaction categorized. 1 more follows a rule with a higher priority.');
        $this->assertSame('Climbing', $this->findSubCategoryName('CLIMB UP PARIS'));
        $this->assertSame('Travel', $this->findSubCategoryName('CLIMB UP LYON'));
        $this->assertSame('Travel', $this->findSubCategoryName('CLIMB UP BY HAND'));
        $this->assertNull($this->findSubCategoryName('BLOCK OUT'));

        $this->client->request('GET', self::LIST_URL.$this->findRule('climb up')?->getId().'/edit');
        $this->client->submitForm('Save', ['sub_category_transaction_rule[contains]' => 'block out']);

        $this->assertSame('Climbing', $this->findSubCategoryName('BLOCK OUT'));
    }

    public function testConflictsWithOtherRulesAreShown(): void
    {
        $travel = (new SubCategory())->setName('Travel')->setTopCategory($this->subCategory->getTopCategory());
        $this->manager->persist($travel);
        $lyon = (new SubCategoryTransactionRule())->setContains('lyon')->setSubCategory($travel);
        $this->manager->persist($lyon);
        // Not a rival: same sub category
        $this->manager->persist((new SubCategoryTransactionRule())->setContains('up')->setSubCategory($this->subCategory));
        $this->createTransaction('CLIMB UP PARIS', -12.5);
        $this->createTransaction('CLIMB UP LYON', -8);
        $this->manager->flush();
        $rule = ['contains' => 'climb', 'subCategory' => (string) $this->subCategory->getId()];

        $this->assertSame('Matches 2 transactions, 1 in conflict', $this->preview($rule));
        $this->assertSelectorTextContains('.preview-conflict', '1 in conflict with a rule of the same priority: lyon → Travel.');

        // The rules with a higher priority do not agree with each other
        $this->assertSame('Matches 2 transactions, 1 in conflict', $this->preview($rule + ['priority' => '-1']));

        $this->assertSame('Matches 2 transactions', $this->preview($rule + ['priority' => '1']));
        $this->assertSelectorTextSame('.preview-help', 'They are categorized when you save the rule.');

        // Changing the sub category of a rule does not put it in conflict with itself
        $this->assertSame('Matches 1 transaction', $this->preview(['contains' => 'lyon'] + $rule, '/'.$lyon->getId()));
        $this->assertSelectorTextSame('.preview-help', 'They are categorized when you save the rule.');

        $this->client->request('GET', self::LIST_URL.'new');
        $this->client->submitForm('Save', [
            'sub_category_transaction_rule[contains]' => 'climb',
            'sub_category_transaction_rule[subCategory]' => (string) $this->subCategory->getId(),
        ]);
        $this->client->followRedirect();

        $this->assertSelectorTextSame('.alert-success', 'Rule saved, 1 transaction categorized.');
        $this->assertSelectorTextContains('.alert-warning', '1 transaction is in conflict');
        $this->assertNull($this->findSubCategoryName('CLIMB UP LYON'));
    }

    public function testARuleNeedsATextAndASubCategory(): void
    {
        $this->client->request('GET', self::LIST_URL.'new');
        $this->client->submitForm('Save', [
            'sub_category_transaction_rule[contains]' => ' ',
            'sub_category_transaction_rule[amount]' => '-10',
            'sub_category_transaction_rule[operator]' => Operator::EQUALS,
        ]);

        $this->assertSelectorCount(2, '.form-panel .invalid-feedback');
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

    /**
     * @param array<string, string> $fields
     */
    private function preview(array $fields, string $id = ''): ?string
    {
        $crawler = $this->client->request('GET', self::LIST_URL.'preview'.$id, ['sub_category_transaction_rule' => $fields]);
        $this->assertResponseIsSuccessful();
        $section = $crawler->filter('section');

        return count($section) > 0 ? $section->attr('data-summary') : null;
    }

    private function createTransaction(string $label, float $amount): Transaction
    {
        $transaction = (new Transaction())->setLabel($label)->setAmount($amount)->setCreatedAt(new \DateTime('2025-04-02'));
        $this->manager->persist($transaction);

        return $transaction;
    }

    private function findSubCategoryName(string $label): ?string
    {
        return $this->getFreshManager()
            ->getRepository(Transaction::class)
            ->findOneBy(['label' => $label])
            ?->getSubCategory()
            ?->getNameEn()
        ;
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
