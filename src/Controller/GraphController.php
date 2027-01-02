<?php

namespace App\Controller;

use App\Dto\AccountSelection;
use App\Dto\AssetsReport;
use App\Dto\SpendingReport;
use App\Entity\TopCategory;
use App\Repository\AccountRepository;
use App\Repository\TopCategoryRepository;
use App\Repository\TransactionRepository;
use App\Services\AccountSelector;
use App\Services\AssetsReporter;
use App\Services\SpendingReporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The graphs start at the first transaction, so there may be less months than expected.
 */
#[Route('/graph', methods: ['GET'])]
class GraphController extends AbstractController
{
    private const BIGGEST_EXPENSES = 7;

    public function __construct(
        private readonly AccountSelector $accountSelector,
        private readonly SpendingReporter $spendingReporter,
        private readonly TransactionRepository $transactionRepository,
        private readonly TopCategoryRepository $topCategoryRepository,
    ) {
    }

    #[Route('/month', name: 'graph_month')]
    public function month(Request $request): Response
    {
        $selection = $this->accountSelector->selectForSpending($request);
        $range = $this->getMonthRange($selection);

        if (null === $range) {
            return $this->renderEmpty($selection);
        }

        [$first, $last] = $range;
        $month = $this->readMonth($request, $first, $last);
        $isCurrentMonth = $month->format('Y-m') === date('Y-m');

        return $this->render('graph/month.html.twig', [
            'selection' => $selection,
            'report' => $this->spendingReporter->report($selection->selected, max($first, $month->modify('-12 months')), $month),
            'top_categories' => $this->getTopCategories(),
            'biggest_expenses' => $this->transactionRepository->findBiggestExpenses(
                $selection->selected,
                $month,
                $month->modify('last day of'),
                self::BIGGEST_EXPENSES
            ),
            'month' => $month,
            'last_day' => (int) ($isCurrentMonth ? date('j') : $month->format('t')),
            'previous' => $month > $first ? $month->modify('-1 month') : null,
            'next' => $month < $last ? $month->modify('+1 month') : null,
        ]);
    }

    #[Route('/year', name: 'graph_year')]
    public function year(Request $request): Response
    {
        $selection = $this->accountSelector->selectForSpending($request);
        $range = $this->getMonthRange($selection);

        if (null === $range) {
            return $this->renderEmpty($selection);
        }

        [$first, $last] = $range;
        $firstYear = (int) $first->format('Y');
        $lastYear = (int) $last->format('Y');
        $year = max($firstYear, min($lastYear, $request->query->getInt('year', $lastYear)));

        return $this->render('graph/year.html.twig', [
            'selection' => $selection,
            'report' => $this->spendingReporter->report(
                $selection->selected,
                max($first, new \DateTimeImmutable("$year-01-01")),
                min($last, new \DateTimeImmutable("$year-12-01"))
            ),
            'top_categories' => $this->getTopCategories(),
            'year' => $year,
            'previous' => $year > $firstYear ? $year - 1 : null,
            'next' => $year < $lastYear ? $year + 1 : null,
        ]);
    }

    /**
     * Twelve months of spending, up to the given one.
     */
    #[Route('/categories', name: 'graph_categories')]
    public function categories(Request $request): Response
    {
        $selection = $this->accountSelector->selectForSpending($request);
        $range = $this->getMonthRange($selection);

        if (null === $range) {
            return $this->renderEmpty($selection);
        }

        [$first, $last] = $range;
        $to = $this->readMonth($request, $first, $last);
        $from = max($first, $to->modify('-11 months'));
        $report = $this->spendingReporter->report($selection->selected, $from, $to);

        return $this->render('graph/categories.html.twig', [
            'selection' => $selection,
            'report' => $report,
            'top_categories' => $this->getTopCategories(),
            'current_category' => $this->readCategory($request, $report),
            'from' => $from,
            'to' => $to,
            'previous' => $from > $first ? $from->modify('-1 month') : null,
            'next' => $to < $last ? min($last, $to->modify('+12 months')) : null,
        ]);
    }

    /**
     * Twelve whole months, so that yearly expenses count once.
     */
    #[Route('/budget', name: 'graph_budget')]
    public function budget(Request $request): Response
    {
        $selection = $this->accountSelector->selectForSpending($request);
        $range = $this->getMonthRange($selection);

        if (null === $range) {
            return $this->renderEmpty($selection);
        }

        [$first, $last] = $range;
        // The current month is not over, but may be all there is
        $last = max($first, min($last, new \DateTimeImmutable('first day of last month midnight')));
        $to = $this->readMonth($request, $first, $last);
        $from = max($first, $to->modify('-11 months'));

        return $this->render('graph/budget.html.twig', [
            'selection' => $selection,
            'report' => $this->spendingReporter->report($selection->selected, $from, $to),
            'from' => $from,
            'to' => $to,
            'previous' => $from > $first ? $from->modify('-1 month') : null,
            'next' => $to < $last ? min($last, $to->modify('+12 months')) : null,
        ]);
    }

    #[Route('/assets', name: 'graph_assets')]
    public function assets(Request $request, AssetsReporter $assetsReporter, AccountRepository $accountRepository): Response
    {
        $selection = $this->accountSelector->selectForAssets($request);
        $openAccounts = $accountRepository->findAllOpenToday();

        // Leave out the currencies whose accounts were all closed long ago, unless one was picked
        $reports = array_filter(
            $assetsReporter->report($selection->selected),
            fn (AssetsReport $report) => !$selection->isEverySelected
                || $report->hasHistory()
                || array_any($report->accounts, fn (array $row) => in_array($row['account'], $openAccounts, true))
        );

        if ([] === $reports) {
            return $this->renderEmpty($selection);
        }

        return $this->render('graph/assets.html.twig', [
            'selection' => $selection,
            'reports' => $reports,
            'open_accounts' => $openAccounts,
            'currency' => isset($reports[$selection->currency]) ? $selection->currency : array_key_first($reports),
        ]);
    }

    private function renderEmpty(AccountSelection $selection): Response
    {
        return $this->render('graph/empty.html.twig', ['selection' => $selection]);
    }

    /**
     * @return array{\DateTimeImmutable, \DateTimeImmutable}|null the first and last months with a transaction
     */
    private function getMonthRange(AccountSelection $selection): ?array
    {
        $range = $this->transactionRepository->findDateRange($selection->selected);

        return null === $range ? null : [
            new \DateTimeImmutable(substr($range['first'], 0, 7)),
            new \DateTimeImmutable(substr($range['last'], 0, 7)),
        ];
    }

    private function readMonth(Request $request, \DateTimeImmutable $first, \DateTimeImmutable $last): \DateTimeImmutable
    {
        $month = \DateTimeImmutable::createFromFormat('!Y-m', $request->query->getString('month')) ?: $last;

        return max($first, min($last, $month));
    }

    /**
     * @return string|null the biggest category by default, null when nothing was spent
     */
    private function readCategory(Request $request, SpendingReport $report): ?string
    {
        $category = $request->query->getString('category');

        return $request->query->has('category') && isset($report->categories[$category])
            ? $category
            : array_key_first($report->categories);
    }

    /**
     * @return array<string, TopCategory> indexed by id
     */
    private function getTopCategories(): array
    {
        return $this->topCategoryRepository->createQueryBuilder('c', 'c.id')->getQuery()->getResult();
    }
}
