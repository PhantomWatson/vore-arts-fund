<?php
/**
 * @var array<int, list<Project>> $groupedApplications
 * @var \App\View\AppView $this
 * @var array{
 *     takingApplications: ResultSet<FundingCycle>,
 *     voting: ResultSet<FundingCycle>,
 *     nextTakingApplications: FundingCycle|null,
 *     needsAwarding: ResultSet<FundingCycle>,
 *     withApplicationsToReview: array<int, FundingCycle>
 * } $fundingCycles
 * @var ResultSet<Project> $recentOutstandingLoans
 * @var int $outstandingLoanCount
 * @var ResultSet<Report> $recentReports
 * @var \App\Model\Entity\Article|null $article
 * @var ResultSet<Transaction> $recentTransactions
 * @var bool $needsAwarding
 * @var bool $needsReviewing
 * @var bool $fundingCycleWarning
 * @var bool $fundingCycleAlert
 */

use App\Model\Entity\FundingCycle;
use App\Model\Entity\Project;
use App\Model\Entity\Report;
use App\Model\Entity\Transaction;
use Cake\ORM\ResultSet;

$controllers = [
    'Articles' => 'News articles',
    'Transactions' => 'Transactions',
];

$tabs = [
    'Funding Cycles' => 'funding_cycles',
    'Applications' => 'applications',
    'Awarding' => 'awarding',
    'Loans' => 'loans',
    'Reports' => 'reports',
    'Transactions' => 'transactions',
    'Articles' => 'articles',
];


?>

<ul class="nav nav-pills" id="myTab" role="tablist">
    <?php foreach ($tabs as $label => $id): ?>
        <li class="nav-item" role="presentation">
            <button
                class="nav-link <?= $id === array_values($tabs)[0] ? 'active' : '' ?>"
                id="<?= $id ?>-tab"
                data-bs-toggle="tab"
                data-bs-target="#<?= $id ?>-tab-pane"
                type="button" role="tab"
                aria-controls="<?= $id ?>-tab-pane"
                aria-selected="<?= $id === 'funding-cycles' ? 'true' : 'false' ?>"
            >
                <?= $label ?>

                <?php if (
                    ($label == 'Awarding' && $needsAwarding)
                    || ($label == 'Applications' && $needsReviewing)
                ): ?>
                    <i class="fa-solid fa-circle-exclamation" style="color: red;"></i>
                <?php endif; ?>

                <?php if ($label == 'Funding Cycles' && $fundingCycleWarning): ?>
                    <i class="fa-solid fa-triangle-exclamation" style="color: orange;"></i>
                <?php endif; ?>

                <?php if ($label == 'Funding Cycles' && $fundingCycleAlert): ?>
                    <i class="fa-solid fa-circle-exclamation" style="color: red;"></i>
                <?php endif; ?>
            </button>
        </li>
    <?php endforeach; ?>
</ul>

<div class="tab-content" id="admin-index">
    <?php foreach ($tabs as $label => $id): ?>
        <div
            class="tab-pane <?= $id === array_values($tabs)[0] ? 'active' : '' ?>"
            id="<?= $id ?>-tab-pane"
            role="tabpanel"
            aria-labelledby="<?= $id ?>-tab"
            tabindex="0"
        >
            <?= $this->element("Admin/index/$id") ?>
        </div>
    <?php endforeach; ?>
</div>

<script>
    // Remember selected tab
    window.onload = function() {
        document.querySelectorAll('button[data-bs-toggle="tab"]').forEach(function (tab) {
            tab.addEventListener('click', function (e) {
                localStorage.setItem('activeTabId', e.target.id);
            });
        });
        const activeTabId = localStorage.getItem('activeTabId');
        if (activeTabId) {
            const activeTab = new bootstrap.Tab('#' + activeTabId);
            activeTab.show();
        }
    };
</script>
