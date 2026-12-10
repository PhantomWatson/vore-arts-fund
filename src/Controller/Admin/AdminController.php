<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use Cake\Event\EventInterface;
use Cake\Http\Exception\ForbiddenException;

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
        /** @var \App\Model\Entity\FundingCycle|null $fundingCycle */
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
}
