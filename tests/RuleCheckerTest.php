<?php

use App\Entity\Account;
use App\Entity\Operator;
use App\Entity\SubCategory;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\TopCategory;
use App\Entity\Transaction;
use App\Entity\TransactionType;
use App\Repository\SubCategoryTransactionRuleRepository;
use App\Services\RuleChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RuleCheckerTest extends TestCase
{
    private SubCategoryTransactionRuleRepository $ruleRepository;

    private function createTopCategory(): TopCategory
    {
        $topCategory = new TopCategory();
        $topCategory
            ->setName('Test top category expense')
            ->setTransactionType(TransactionType::EXPENSES)
        ;

        return $topCategory;
    }

    private function createSubCategory(string $name = 'Test sub category expense 1'): SubCategory
    {
        $subCategory = new SubCategory();
        $subCategory
            ->setName($name)
            ->setTopCategory($this->createTopCategory())
        ;

        return $subCategory;
    }

    private function createTransaction(string $label, float $amount): Transaction
    {
        $transaction = new Transaction();
        $transaction
            ->setAccount((new Account())->setName('Fake account')->setCurrency('EUR'))
            ->setAmount($amount)
            ->setCreatedAt(new DateTime('now'))
            ->setLabel($label)
        ;

        return $transaction;
    }

    /**
     * @param SubCategoryTransactionRule[] $rules
     */
    private function mockSubCategoryTransactionRuleRepository(array $rules): void
    {
        $this->ruleRepository = $this->createMock(SubCategoryTransactionRuleRepository::class);
        $this->ruleRepository->expects($this->any())
            ->method('findAllToApply')
            ->willReturn($rules)
        ;
    }

    public function testRuleIsChecked(): void
    {
        $rule = new SubCategoryTransactionRule();
        $rule
            ->setContains('dummy text')
            ->setSubCategory($this->createSubCategory())
        ;

        $this->mockSubCategoryTransactionRuleRepository([$rule]);
        $ruleChecker = new RuleChecker($this->ruleRepository);
        $transaction1 = $this->createTransaction('Some dummy TEXT here', -22);
        $transaction2 = $this->createTransaction('Some even dummier text here', -22);

        $this->assertEquals($ruleChecker->getMatchingSubCategory($transaction1), $this->createSubCategory());
        $this->assertNull($ruleChecker->getMatchingSubCategory($transaction2));
    }

    public function testRuleWithAmountIsNotChecked(): void
    {
        $rule = new SubCategoryTransactionRule();
        $rule
            ->setContains('dummy text')
            ->setSubCategory($this->createSubCategory())
            ->setAmount(-23)
            ->setOperator(Operator::EQUALS)
        ;

        $this->mockSubCategoryTransactionRuleRepository([$rule]);
        $ruleChecker = new RuleChecker($this->ruleRepository);
        $transaction1 = $this->createTransaction('Some dummy text here', -22);

        $this->assertNull($ruleChecker->getMatchingSubCategory($transaction1), $this->createSubCategory());
    }

    public function testRuleWithAmountIsChecked(): void
    {
        $rule = new SubCategoryTransactionRule();
        $rule
            ->setContains('dummy text')
            ->setSubCategory($this->createSubCategory())
            ->setAmount(-23)
            ->setOperator(Operator::EQUALS)
        ;

        $this->mockSubCategoryTransactionRuleRepository([$rule]);
        $ruleChecker = new RuleChecker($this->ruleRepository);
        $transaction1 = $this->createTransaction('Some dummy text here', -23);

        $this->assertNotNull($ruleChecker->getMatchingSubCategory($transaction1), $this->createSubCategory());
    }

    /**
     * Multiple matches with different categories.
     */
    public function testExceptionIsThrown(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Multiple rules are matching the transaction');
        $rule1 = new SubCategoryTransactionRule();
        $rule1
            ->setContains('dummy text')
            ->setSubCategory($this->createSubCategory())
        ;
        $rule2 = new SubCategoryTransactionRule();
        $rule2
            ->setContains('some text')
            ->setSubCategory($this->createSubCategory('Test sub category expense 2'))
        ;

        $this->mockSubCategoryTransactionRuleRepository([$rule1, $rule2]);
        $ruleChecker = new RuleChecker($this->ruleRepository);
        $transaction = $this->createTransaction('Here is some text and dummy text here', -22);
        $ruleChecker->getMatchingSubCategory($transaction);
    }

    /**
     * Multiple matches but for the same category.
     */
    public function testExceptionIsNotThrown(): void
    {
        $rule1 = new SubCategoryTransactionRule();
        $rule1
            ->setContains('dummy text')
            ->setSubCategory($this->createSubCategory())
        ;
        $rule2 = new SubCategoryTransactionRule();
        $rule2
            ->setContains('some text')
            ->setSubCategory($this->createSubCategory())
        ;

        $this->mockSubCategoryTransactionRuleRepository([$rule1, $rule2]);
        $ruleChecker = new RuleChecker($this->ruleRepository);
        $transaction = $this->createTransaction('Here is some text and dummy text here', -22);

        $this->assertEquals($ruleChecker->getMatchingSubCategory($transaction), $this->createSubCategory());
    }

    public function testPriorityMatters(): void
    {
        $rule1 = new SubCategoryTransactionRule();
        $rule1
            ->setContains('dummy text')
            ->setSubCategory($this->createSubCategory())
        ;
        $rule2 = new SubCategoryTransactionRule();
        $rule2
            ->setContains('some text')
            ->setSubCategory($this->createSubCategory('Test sub category expense 2'))
            ->setPriority(1)
        ;

        $this->mockSubCategoryTransactionRuleRepository([$rule1, $rule2]);
        $ruleChecker = new RuleChecker($this->ruleRepository);
        $transaction = $this->createTransaction('Here is some text and dummy text here', -22);

        $this->assertEquals($ruleChecker->getMatchingSubCategory($transaction), $rule2->getSubCategory());
    }

    public function testAccentedLabelMatchesRuleWithAnotherCase(): void
    {
        $rule = new SubCategoryTransactionRule();
        $rule
            ->setContains('prélèvement edf')
            ->setSubCategory($this->createSubCategory())
        ;

        $this->mockSubCategoryTransactionRuleRepository([$rule]);
        $ruleChecker = new RuleChecker($this->ruleRepository);
        $transaction = $this->createTransaction('PRÉLÈVEMENT EDF 12/03', -50);

        $this->assertEquals($ruleChecker->getMatchingSubCategory($transaction), $this->createSubCategory());
    }

    public function testAccentedRuleMatchesLabelWithAnotherCase(): void
    {
        $rule = new SubCategoryTransactionRule();
        $rule
            ->setContains('CAFÉ DU PORT')
            ->setSubCategory($this->createSubCategory())
        ;

        $this->mockSubCategoryTransactionRuleRepository([$rule]);
        $ruleChecker = new RuleChecker($this->ruleRepository);
        $transaction = $this->createTransaction('cb café du port', -4);

        $this->assertEquals($ruleChecker->getMatchingSubCategory($transaction), $this->createSubCategory());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function labelsMatchingDespiteAccentsOrSpacingProvider(): array
    {
        return [
            'label without accents, rule with accents' => ['prélèvement edf', 'PRELEVEMENT EDF 12/03'],
            'label with accents, rule without accents' => ['cafe du port', 'CB CAFÉ DU PORT'],
            'double space in label' => ['cb carrefour', 'CB  CARREFOUR'],
            'non-breaking space in label' => ['cb carrefour', "CB\u{00A0}CARREFOUR"],
            'tab in label' => ['cb carrefour', "CB\tCARREFOUR"],
            'double space in rule' => ['cb  carrefour', 'CB CARREFOUR'],
        ];
    }

    #[DataProvider('labelsMatchingDespiteAccentsOrSpacingProvider')]
    public function testRuleMatchesDespiteAccentsOrSpacing(string $contains, string $label): void
    {
        $rule = new SubCategoryTransactionRule();
        $rule
            ->setContains($contains)
            ->setSubCategory($this->createSubCategory())
        ;

        $this->mockSubCategoryTransactionRuleRepository([$rule]);
        $ruleChecker = new RuleChecker($this->ruleRepository);
        $transaction = $this->createTransaction($label, -10);

        $this->assertEquals($ruleChecker->getMatchingSubCategory($transaction), $this->createSubCategory());
    }

    public function testRuleDoesNotMatchWhenWordsAreGlued(): void
    {
        $rule = new SubCategoryTransactionRule();
        $rule
            ->setContains('cb carrefour')
            ->setSubCategory($this->createSubCategory())
        ;

        $this->mockSubCategoryTransactionRuleRepository([$rule]);
        $ruleChecker = new RuleChecker($this->ruleRepository);
        $transaction = $this->createTransaction('CBCARREFOUR', -10);

        $this->assertNull($ruleChecker->getMatchingSubCategory($transaction));
    }

    public function testTheTransactionsOfARuleAreFiltered(): void
    {
        $this->mockSubCategoryTransactionRuleRepository([]);
        $ruleChecker = new RuleChecker($this->ruleRepository);
        $transactions = [
            'small' => $this->createTransaction('CB CARREFOUR', -10),
            'big' => $this->createTransaction('Cb Carrefour', -100),
            'refund' => $this->createTransaction('CB CARREFOUR', 10),
            'other' => $this->createTransaction('CB AUCHAN', -100),
        ];

        // Not finished yet: any type of transaction matches
        $rule = (new SubCategoryTransactionRule())->setContains('carrefour');
        $this->assertSame(['small', 'big', 'refund'], array_keys($ruleChecker->filterMatching($rule, $transactions)));

        $rule->setSubCategory($this->createSubCategory());
        $this->assertSame(['small', 'big'], array_keys($ruleChecker->filterMatching($rule, $transactions)));

        $rule->setAmount(-50)->setOperator(Operator::LOWER_THAN_OR_EQUAL);
        $this->assertSame(['big'], array_keys($ruleChecker->filterMatching($rule, $transactions)));
    }
}
