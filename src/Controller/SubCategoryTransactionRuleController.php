<?php

namespace App\Controller;

use App\Entity\SubCategory;
use App\Entity\SubCategoryTransactionRule;
use App\Entity\Transaction;
use App\FilterForm\SubCategoryTransactionRuleFilterType;
use App\Form\SubCategoryTransactionRuleType;
use App\Services\RuleApplier;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Spiriit\Bundle\FormFilterBundle\Filter\FilterBuilderUpdaterInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/sub/category/transaction/rule')]
class SubCategoryTransactionRuleController extends AbstractController
{
    public function __construct(
        private readonly RuleApplier $ruleApplier,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/', name: 'sub_category_transaction_rule_index', methods: ['GET'])]
    public function index(
        Request $request,
        FormFactoryInterface $formFactory,
        EntityManagerInterface $entityManager,
        FilterBuilderUpdaterInterface $filterBuilderUpdater,
    ): Response {
        $hasFilters = false;
        $filterForm = $formFactory->create(SubCategoryTransactionRuleFilterType::class);

        $queryBuilder = $entityManager->createQueryBuilder()
            ->select('rule', 'subCategory', 'topCategory')
            ->from(SubCategoryTransactionRule::class, 'rule')
            ->innerJoin('rule.subCategory', 'subCategory')
            ->innerJoin('subCategory.topCategory', 'topCategory')
            ->orderBy('subCategory.'.SubCategory::getNameField(), 'asc')
            ->addOrderBy('rule.contains', 'asc')
        ;

        if ($request->query->has($filterForm->getName())) {
            $hasFilters = true;
            $filterForm->submit($request->query->all($filterForm->getName()));
            $filterBuilderUpdater->addFilterConditions($filterForm, $queryBuilder);
        }

        /** @var SubCategoryTransactionRule[] $rules */
        $rules = $queryBuilder->getQuery()->getResult();
        $rulesBySubCategory = [];

        foreach ($rules as $rule) {
            $rulesBySubCategory[(string) $rule->getSubCategory()->getId()][] = $rule;
        }

        return $this->render('sub_category_transaction_rule/index.html.twig', [
            'rules_by_sub_category' => $rulesBySubCategory,
            'filter_form' => $filterForm->createView(),
            'has_filters' => $hasFilters,
        ]);
    }

    #[Route('/new', name: 'sub_category_transaction_rule_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ManagerRegistry $doctrine): Response
    {
        $subCategoryTransactionRule = new SubCategoryTransactionRule();

        if ($request->query->has('transaction')) {
            $transaction = $doctrine
                ->getManager()
                ->getRepository(Transaction::class)
                ->find($request->query->get('transaction'))
            ;
            $subCategoryTransactionRule
                ->setContains($transaction->getLabel())
                ->setSubCategory($transaction->getSubCategory())
            ;
        }

        $form = $this->createForm(SubCategoryTransactionRuleType::class, $subCategoryTransactionRule);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $doctrine->getManager();
            $entityManager->persist($subCategoryTransactionRule);
            $entityManager->flush();
            $this->applyRule($subCategoryTransactionRule);

            $referer = $request->request->getString('referer');

            // Back to the list the transaction was found in
            if ($request->query->has('transaction') && '' !== $referer) {
                return $this->redirect($referer);
            }

            return $this->redirectToRoute('sub_category_transaction_rule_index');
        }

        return $this->render('sub_category_transaction_rule/new.html.twig', [
            'sub_category_transaction_rule' => $subCategoryTransactionRule,
            'form' => $form->createView(),
        ]);
    }

    /**
     * What the rule being written matches: called while the form is filled in, nothing is saved.
     */
    #[Route('/preview/{id?}', name: 'sub_category_transaction_rule_preview', methods: ['GET'])]
    public function preview(Request $request, ?SubCategoryTransactionRule $rule = null): Response
    {
        $rule ??= new SubCategoryTransactionRule();
        $form = $this->createForm(SubCategoryTransactionRuleType::class, $rule, ['csrf_protection' => false]);
        $form->submit($request->query->all($form->getName()));

        // An amount without its operator would be ignored: wait for both
        $canBePreviewed = '' !== (string) $rule->getContains() && $rule->isComplete() && $form['amount']->isSynchronized();

        return $this->render('sub_category_transaction_rule/_preview.html.twig', [
            'preview' => $canBePreviewed ? $this->ruleApplier->preview($rule) : null,
        ]);
    }

    #[Route('/{id}/edit', name: 'sub_category_transaction_rule_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, SubCategoryTransactionRule $subCategoryTransactionRule, ManagerRegistry $doctrine): Response
    {
        $form = $this->createForm(SubCategoryTransactionRuleType::class, $subCategoryTransactionRule);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $doctrine->getManager()->flush();
            $this->applyRule($subCategoryTransactionRule);

            return $this->redirectToRoute('sub_category_transaction_rule_index');
        }

        return $this->render('sub_category_transaction_rule/edit.html.twig', [
            'sub_category_transaction_rule' => $subCategoryTransactionRule,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'sub_category_transaction_rule_delete', methods: ['DELETE'])]
    public function delete(
        Request $request,
        SubCategoryTransactionRule $subCategoryTransactionRule,
        ManagerRegistry $doctrine,
    ): Response {
        if ($this->isCsrfTokenValid('delete'.$subCategoryTransactionRule->getId(), $request->request->getString('_token'))) {
            $entityManager = $doctrine->getManager();
            $entityManager->remove($subCategoryTransactionRule);
            $entityManager->flush();
        }

        return $this->redirectToRoute('sub_category_transaction_rule_index');
    }

    private function applyRule(SubCategoryTransactionRule $rule): void
    {
        $outcome = $this->ruleApplier->apply($rule);
        $message = $this->translator->trans('rule_saved', ['%count%' => $outcome->categorizedCount]);

        if ($outcome->overruledCount > 0) {
            $message .= ' '.$this->translator->trans('rule_overruled', ['%count%' => $outcome->overruledCount]);
        }

        $this->addFlash('success', $message);

        if ($outcome->conflictCount > 0) {
            $this->addFlash('warning', $this->translator->trans('rule_conflicts', ['%count%' => $outcome->conflictCount]));
        }
    }
}
