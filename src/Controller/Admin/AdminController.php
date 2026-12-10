<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Model\Entity\FundingCycle;
use App\Model\Entity\Project;
use Cake\Event\EventInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\ORM\ResultSet;

class AdminController extends AppController
{
    /**
     * @return void
     */
    public function index()
    {
        $this->title('Admin Dashboard');
        $this->setCurrentBreadcrumb('Admin');

        // Funding cycles
        $fundingCyclesTable = $this->fetchTable('FundingCycles');
        $fundingCycles = [
            'takingApplications' => $fundingCyclesTable
                ->find('currentApplying')
                ->find('orderedDesc')
                ->all(),
            'voting' => $fundingCyclesTable
                ->find('currentVoting')
                ->find('orderedDesc')
                ->all(),
            'needsAwarding' => $fundingCyclesTable
                ->find('needsAwarding')
                ->find('orderedDesc')
                ->all(),
            'nextTakingApplications' => $fundingCyclesTable
                ->find('future')
                ->find('nextApplying')
                ->first(),
        ];

        // Applications (everything in any non-finalized funding cycles)
        /** @var FundingCycle|null $fundingCycle */
        $projectsTable = $this->fetchTable('Projects');
        $applications = $projectsTable
            ->find('notDeleted')
            ->contain(['Users'])
            ->notMatching('FundingCycles', function ($q) {
                return $q->where(['FundingCycles.is_finalized' => true]);
            })
            ->orderByAsc('Projects.funding_cycle_id')
            ->orderByAsc('Projects.title')
            ->all();
        $groupedApplications = [];
        foreach ($applications as $application) {
            $fundingCycleId = $application->funding_cycle_id;
            $groupedApplications[$fundingCycleId][] = $application;
        }
        $fundingCycles['withApplicationsToReview'] = [];
        foreach (array_keys($groupedApplications) as $fundingCycleId) {
            $fundingCycles['withApplicationsToReview'][$fundingCycleId] = $fundingCyclesTable->get($fundingCycleId);
        }

        // Loans
        $totalOutstandingLoansQuery = $projectsTable
            ->find('withOutstandingLoan')
            ->orderByDesc('loan_awarded_date');
        $recentOutstandingLoans = $totalOutstandingLoansQuery->limit(10)->all();
        $outstandingLoanCount = $totalOutstandingLoansQuery->count();

        // Reports
        $recentReports = $this->fetchTable('Reports')
            ->find()
            ->contain(['Projects'])
            ->orderByDesc('Reports.created')
            ->limit(10)
            ->all();

        // Transactions
        $recentTransactions = $this->fetchTable('Transactions')
            ->find()
            ->contain(['Users'])
            ->orderByDesc('Transactions.created')
            ->limit(5)
            ->all();

        // Articles
        $article = $this->fetchTable('Articles')
            ->find()
            ->contain(['Images'])
            ->where(['is_published' => true])
            ->orderByDesc('dated')
            ->first();

        // Alerts
        $this->set([
            'needsReviewing' => $this->needsReviewAlert($groupedApplications),
            'needsAwarding' => $this->needsAwardingAlert($fundingCycles),
            'fundingCycleWarning' => $this->needsFundingCycleWarning($fundingCycles),
            'fundingCycleAlert' => $this->needsFundingCycleAlert($fundingCycles),
        ]);

        $this->set(compact(
            'article',
            'fundingCycles',
            'groupedApplications',
            'outstandingLoanCount',
            'recentOutstandingLoans',
            'recentReports',
            'recentTransactions',
        ));
    }

    /**
     * @param array<int, list<Project>> $groupedApplications
     * @return bool
     */
    private function needsReviewAlert(array $groupedApplications): bool
    {
        foreach ($groupedApplications as $applications) {
            foreach ($applications as $application) {
                if ($application->status_id == Project::STATUS_UNDER_REVIEW) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array{needsAwarding: ResultSet} $fundingCycles
     * @return bool
     */
    private function needsAwardingAlert(array $fundingCycles): bool
    {
        return !$fundingCycles['needsAwarding']->isEmpty();
    }

    /**
     * beforeFilter callback.
     *
     * @param \Cake\Event\EventInterface $event Event.
     * @return void
     */
    public function beforeFilter(EventInterface $event): void
    {
        $user = $this->getAuthUser();
        if (!$user) {
            $event->setResult($this->redirect('/login'));
            return;
        }
        if (!($user->is_admin ?? false)) {
            throw new ForbiddenException();
        }
        $this->addBreadcrumbAfterHome('Admin', ['controller' => 'Admin', 'action' => 'index']);

        parent::beforeFilter($event);
    }

    /**
     * @param array{
     *     takingApplications: ResultSet,
     *     voting: ResultSet,
     *     needsAwarding: ResultSet
     * } $fundingCycles
     * @return bool
     */
    private function needsFundingCycleWarning(array $fundingCycles): bool
    {
        return $fundingCycles['takingApplications']->count() > 1
            || $fundingCycles['voting']->count() > 1
            || $fundingCycles['needsAwarding']->count() > 1;
    }

    /**
     * @param array{
     *     takingApplications: ResultSet,
     *     nextTakingApplications: FundingCycle|null
     * } $fundingCycles
     * @return bool
     */
    private function needsFundingCycleAlert(array $fundingCycles): bool
    {
        return $fundingCycles['takingApplications']->isEmpty()
            || !$fundingCycles['nextTakingApplications'];
    }
}
