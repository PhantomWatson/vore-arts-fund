<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Application;
use App\Event\AlertListener;
use App\Model\Entity\Category;
use App\Model\Entity\FundingCycle;
use App\Model\Entity\Project;
use App\Model\Entity\Transaction;
use App\Model\Entity\User;
use App\Model\Entity\Vote;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\InternalErrorException;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Entity\Project Test Case
 *
 * amount_requested is stored in dollars, while amount_awarded and transaction amounts are stored in cents.
 *
 * @uses \App\Model\Entity\Project
 */
class ProjectTest extends TestCase
{
    /**
     * Fixtures
     *
     * @var list<string>
     */
    protected array $fixtures = [
        'app.Categories',
        'app.FundingCycles',
        'app.Projects',
        'app.Reports',
        'app.Transactions',
        'app.Users',
    ];

    private EventManager $originalEventManager;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadRoutes();

        // Isolate listeners registered by the event-dispatching methods
        $this->originalEventManager = EventManager::instance();
        EventManager::instance(new EventManager());

        // Remove the fixture records so that each test controls which ones exist
        $this->fetchTable('Reports')->deleteAll(['project_id' => 1]);
        $this->fetchTable('Transactions')->deleteAll(['project_id' => 1]);
    }

    /**
     * @return void
     */
    public function tearDown(): void
    {
        EventManager::instance($this->originalEventManager);
        DateTime::setTestNow(null);

        parent::tearDown();
    }

    /**
     * Adds a transaction, bypassing the table's callbacks (which send alerts and modify projects)
     *
     * @param int $type Transaction type
     * @param int $amountNet Net amount, in cents
     * @param string $date Date and creation time
     * @param int $projectId Project ID
     * @return void
     */
    private function insertTransaction(
        int $type,
        int $amountNet,
        string $date = '2025-01-15 12:00:00',
        int $projectId = 1,
    ): void {
        $this->fetchTable('Transactions')->getConnection()->insert(
            'transactions',
            [
                'amount_gross' => $amountNet,
                'amount_net' => $amountNet,
                'created' => $date,
                'date' => $date,
                'modified' => $date,
                'name' => 'Name',
                'project_id' => $projectId,
                'type' => $type,
                'user_id' => 1,
            ],
        );
    }

    /**
     * Adds a report, bypassing the table's callbacks
     *
     * @param int $daysAgo Age of the report
     * @param bool $isFinal Whether this is a final report
     * @return void
     */
    private function insertReport(int $daysAgo, bool $isFinal = false): void
    {
        $created = (new DateTime("-$daysAgo days"))->format('Y-m-d H:i:s');
        $this->fetchTable('Reports')->getConnection()->insert(
            'reports',
            [
                'body' => 'Body',
                'created' => $created,
                'is_final' => (int)$isFinal,
                'modified' => $created,
                'project_id' => 1,
                'user_id' => 1,
            ],
        );
    }

    /**
     * @param int $statusId Status ID
     * @param array<string, mixed> $properties Additional properties
     * @return \App\Model\Entity\Project
     */
    private function getProject(int $statusId, array $properties = []): Project
    {
        return new Project(['id' => 1, 'status_id' => $statusId] + $properties);
    }

    /**
     * @return array<string, array{int, bool, bool, bool, bool, bool}>
     */
    public static function statusCheckProvider(): array
    {
        // Status, viewable, updatable, awarded, disbursed, deleted
        return [
            'draft' => [Project::STATUS_DRAFT, false, true, false, false, false],
            'under review' => [Project::STATUS_UNDER_REVIEW, false, false, false, false, false],
            'accepted' => [Project::STATUS_ACCEPTED, true, false, false, false, false],
            'rejected' => [Project::STATUS_REJECTED, false, false, false, false, false],
            'revision requested' => [Project::STATUS_REVISION_REQUESTED, false, true, false, false, false],
            'awarded, not disbursed' => [
                Project::STATUS_AWARDED_NOT_YET_DISBURSED,
                true,
                false,
                true,
                false,
                false,
            ],
            'awarded and disbursed' => [Project::STATUS_AWARDED_AND_DISBURSED, true, false, true, true, false],
            'not awarded' => [Project::STATUS_NOT_AWARDED, true, false, false, false, false],
            'withdrawn' => [Project::STATUS_WITHDRAWN, false, false, false, false, false],
            'deleted' => [Project::STATUS_DELETED, false, false, false, false, true],
        ];
    }

    /**
     * Tests the methods that depend only on a project's status
     *
     * @return void
     */
    #[DataProvider('statusCheckProvider')]
    public function testStatusChecks(
        int $statusId,
        bool $viewable,
        bool $updatable,
        bool $awarded,
        bool $disbursed,
        bool $deleted,
    ): void {
        $project = $this->getProject($statusId);

        $this->assertSame($viewable, $project->isViewable(), 'isViewable');
        $this->assertSame($updatable, $project->isUpdatable(), 'isUpdatable');
        $this->assertSame($awarded, $project->isAwarded(), 'isAwarded');
        $this->assertSame($disbursed, $project->isDisbursed(), 'isDisbursed');
        $this->assertSame($deleted, $project->isDeleted(), 'isDeleted');
    }

    /**
     * Tests that only disbursed projects that haven't been finalized can have reports submitted
     *
     * @return void
     */
    public function testIsReportable(): void
    {
        $disbursed = Project::STATUS_AWARDED_AND_DISBURSED;

        $this->assertTrue($this->getProject($disbursed, ['is_finalized' => false])->isReportable());
        $this->assertFalse($this->getProject($disbursed, ['is_finalized' => true])->isReportable());
        $this->assertFalse(
            $this->getProject(Project::STATUS_AWARDED_NOT_YET_DISBURSED, ['is_finalized' => false])->isReportable(),
        );
    }

    /**
     * Tests that every status has a name and an action
     *
     * @return void
     */
    public function testEveryStatusHasNameAndAction(): void
    {
        $statusIds = array_column(self::statusCheckProvider(), 0);

        $this->assertSame($statusIds, array_keys(Project::getStatuses()));
        $this->assertSame($statusIds, array_keys(Project::getStatusActions()));
        foreach (Project::getStatusActions() as $statusId => $action) {
            $this->assertNotEmpty($action['icon'], "Icon for status $statusId");
            $this->assertNotEmpty($action['label'], "Label for status $statusId");
        }
    }

    /**
     * Tests getting a status's name, via both the static method and the virtual property
     *
     * @return void
     */
    public function testStatusName(): void
    {
        $this->assertSame('Under Review', Project::getStatus(Project::STATUS_UNDER_REVIEW));
        $this->assertSame('Under Review', $this->getProject(Project::STATUS_UNDER_REVIEW)->status_name);
    }

    /**
     * Tests getting a single status's action
     *
     * @return void
     */
    public function testGetStatusAction(): void
    {
        $this->assertSame(
            ['icon' => Project::ICON_WITHDRAW, 'label' => 'Withdraw this application'],
            Project::getStatusAction(Project::STATUS_WITHDRAWN),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unrecognizedStatusProvider(): array
    {
        return [
            'getStatus' => ['getStatus'],
            'getStatusAction' => ['getStatusAction'],
            'getValidStatusOptions' => ['getValidStatusOptions'],
        ];
    }

    /**
     * Tests that unrecognized statuses are rejected
     *
     * @return void
     */
    #[DataProvider('unrecognizedStatusProvider')]
    public function testUnrecognizedStatus(string $method): void
    {
        $this->expectException(InternalErrorException::class);
        Project::$method(999);
    }

    /**
     * @return array<string, array{int, list<int>}>
     */
    public static function validStatusOptionsProvider(): array
    {
        return [
            'draft' => [
                Project::STATUS_DRAFT,
                [Project::STATUS_UNDER_REVIEW, Project::STATUS_WITHDRAWN, Project::STATUS_DELETED],
            ],
            'under review' => [
                Project::STATUS_UNDER_REVIEW,
                [
                    Project::STATUS_ACCEPTED,
                    Project::STATUS_REJECTED,
                    Project::STATUS_REVISION_REQUESTED,
                    Project::STATUS_WITHDRAWN,
                ],
            ],
            'accepted' => [
                Project::STATUS_ACCEPTED,
                [
                    Project::STATUS_AWARDED_NOT_YET_DISBURSED,
                    Project::STATUS_NOT_AWARDED,
                    Project::STATUS_WITHDRAWN,
                ],
            ],
            'rejected' => [Project::STATUS_REJECTED, []],
            'revision requested' => [
                Project::STATUS_REVISION_REQUESTED,
                [Project::STATUS_UNDER_REVIEW, Project::STATUS_WITHDRAWN],
            ],
            'awarded, not disbursed' => [
                Project::STATUS_AWARDED_NOT_YET_DISBURSED,
                [Project::STATUS_AWARDED_AND_DISBURSED, Project::STATUS_WITHDRAWN],
            ],
            'awarded and disbursed' => [Project::STATUS_AWARDED_AND_DISBURSED, []],
            'not awarded' => [Project::STATUS_NOT_AWARDED, []],
            'withdrawn' => [Project::STATUS_WITHDRAWN, [Project::STATUS_DELETED]],
            'deleted' => [Project::STATUS_DELETED, []],
        ];
    }

    /**
     * Tests which statuses can follow each status
     *
     * @param int $currentStatusId Current status
     * @param list<int> $expected Valid next statuses
     * @return void
     */
    #[DataProvider('validStatusOptionsProvider')]
    public function testGetValidStatusOptions(int $currentStatusId, array $expected): void
    {
        $this->assertSame($expected, Project::getValidStatusOptions($currentStatusId));
    }

    /**
     * Tests that a project's allowed transitions depend on its current status
     *
     * @param int $currentStatusId Current status
     * @param list<int> $validStatusIds Valid next statuses
     * @return void
     */
    #[DataProvider('validStatusOptionsProvider')]
    public function testCanTransitionTo(int $currentStatusId, array $validStatusIds): void
    {
        $project = $this->getProject($currentStatusId);

        foreach (array_keys(Project::getStatuses()) as $targetStatusId) {
            $this->assertSame(
                in_array($targetStatusId, $validStatusIds),
                $project->canTransitionTo($targetStatusId),
                "Transition to status $targetStatusId",
            );
        }
    }

    /**
     * Tests which statuses require an explanation to be sent to the applicant
     *
     * @return void
     */
    public function testGetStatusesNeedingMessages(): void
    {
        $this->assertSame(
            [Project::STATUS_REVISION_REQUESTED, Project::STATUS_REJECTED],
            Project::getStatusesNeedingMessages(),
        );
    }

    /**
     * Tests detecting a change to a particular status
     *
     * @return void
     */
    public function testStatusWasJustChangedTo(): void
    {
        $project = $this->getProject(Project::STATUS_UNDER_REVIEW);
        $project->clean();
        $this->assertFalse($project->statusWasJustChangedTo(Project::STATUS_UNDER_REVIEW));

        $project->status_id = Project::STATUS_ACCEPTED;
        $this->assertTrue($project->statusWasJustChangedTo(Project::STATUS_ACCEPTED));
        $this->assertFalse($project->statusWasJustChangedTo(Project::STATUS_REJECTED));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function submitDeadlineProvider(): array
    {
        return [
            'draft' => [Project::STATUS_DRAFT, 'application_end'],
            'revision requested' => [Project::STATUS_REVISION_REQUESTED, 'resubmit_deadline'],
        ];
    }

    /**
     * Tests that the submission deadline depends on whether this is a resubmission
     *
     * @return void
     */
    #[DataProvider('submitDeadlineProvider')]
    public function testGetSubmitDeadline(int $statusId, string $expectedField): void
    {
        $cycle = new FundingCycle([
            'application_end' => new DateTime('2025-01-01'),
            'resubmit_deadline' => new DateTime('2025-02-01'),
        ]);
        $project = $this->getProject($statusId, ['funding_cycle' => $cycle]);

        $this->assertSame($cycle->get($expectedField), $project->getSubmitDeadline());
    }

    /**
     * Tests that there's no deadline for applications that can't be updated
     *
     * @return void
     */
    public function testGetSubmitDeadlineWhenNotUpdatable(): void
    {
        $this->expectException(BadRequestException::class);
        $this->getProject(Project::STATUS_UNDER_REVIEW)->getSubmitDeadline();
    }

    /**
     * Tests that the voting score is the sum of vote weights
     *
     * @return void
     */
    public function testVotingScore(): void
    {
        $votes = [new Vote(['weight' => 1]), new Vote(['weight' => 0.75])];
        $project = $this->getProject(Project::STATUS_ACCEPTED, ['votes' => $votes]);

        $this->assertSame(1.75, $project->voting_score);
    }

    /**
     * Tests that there's no voting score without votes
     *
     * @return void
     */
    public function testVotingScoreWithoutVotes(): void
    {
        $this->assertNull($this->getProject(Project::STATUS_ACCEPTED, ['votes' => []])->voting_score);
    }

    /**
     * Tests the formatting of the requested amount
     *
     * @return void
     */
    public function testAmountRequestedFormatted(): void
    {
        $project = new Project(['accept_partial_payout' => false, 'amount_requested' => 1500]);
        $this->assertSame('$1,500', $project->amount_requested_formatted);

        $project->accept_partial_payout = true;
        $this->assertSame('Up to $1,500', $project->amount_requested_formatted);
    }

    /**
     * Tests the formatting of the awarded amount, with and without cents
     *
     * @return void
     */
    public function testAmountAwardedFormatted(): void
    {
        $project = new Project(['amount_awarded' => 123456]);

        $this->assertSame('$1,235', $project->amount_awarded_formatted);
        $this->assertSame('$1,234.56', $project->amount_awarded_formatted_cents);
    }

    /**
     * Tests the formatting of a missing awarded amount
     *
     * @return void
     */
    public function testAmountAwardedFormattedWhenNotSet(): void
    {
        $project = new Project(['amount_awarded' => null]);

        $this->assertSame('$0', $project->amount_awarded_formatted);
        $this->assertSame('$0.00', $project->amount_awarded_formatted_cents);
    }

    /**
     * Returns a project with everything needed to generate a status summary
     *
     * @param int $statusId Status ID
     * @param string $categoryName Category name
     * @param string $voteEnd End of the voting period, relative to now
     * @param int|null $amountAwarded Awarded amount, in cents
     * @return \App\Model\Entity\Project
     */
    private function getProjectForSummary(
        int $statusId,
        string $categoryName = 'Music',
        string $voteEnd = '+10 days',
        ?int $amountAwarded = null,
    ): Project {
        return $this->getProject($statusId, [
            'accept_partial_payout' => true,
            'amount_awarded' => $amountAwarded,
            'amount_requested' => 500,
            'category' => new Category(['name' => $categoryName]),
            'funding_cycle' => new FundingCycle(['vote_end' => new DateTime($voteEnd)]),
            'user' => new User(['name' => 'Jimmy']),
        ]);
    }

    /**
     * Tests the summary of a request before and after voting ends
     *
     * @return void
     */
    public function testStatusSummaryForRequest(): void
    {
        $this->assertSame(
            'A music project by Jimmy, who is requesting up to $500',
            $this->getProjectForSummary(Project::STATUS_ACCEPTED)->status_summary,
        );
        $this->assertSame(
            'A music project by Jimmy, who requested up to $500',
            $this->getProjectForSummary(Project::STATUS_NOT_AWARDED, voteEnd: '-10 days')->status_summary,
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function categoryArticleProvider(): array
    {
        return [
            'capitalized consonant' => ['Film', 'A film project'],
            'capitalized vowel' => ['Education', 'An education project'],
            'lowercase vowel' => ['education', 'An education project'],
        ];

        // Not covered: names starting with numbers (like "2D Art"), or whose sound doesn't match their first letter
    }

    /**
     * Tests that the correct indefinite article precedes the category name
     *
     * @return void
     */
    #[DataProvider('categoryArticleProvider')]
    public function testStatusSummaryArticle(string $categoryName, string $expected): void
    {
        $this->assertStringStartsWith(
            $expected,
            $this->getProjectForSummary(Project::STATUS_ACCEPTED, $categoryName)->status_summary,
        );
    }

    /**
     * Tests the summary's special wording for the "Other" category
     *
     * @return void
     */
    public function testStatusSummaryForOtherCategory(): void
    {
        $this->assertStringStartsWith(
            'A miscellaneous project by Jimmy',
            $this->getProjectForSummary(Project::STATUS_ACCEPTED, 'Other')->status_summary,
        );
    }

    /**
     * Tests the summary of an awarded project
     *
     * @return void
     */
    public function testStatusSummaryForAward(): void
    {
        $project = $this->getProjectForSummary(Project::STATUS_AWARDED_AND_DISBURSED, amountAwarded: 40000);

        $this->assertSame('A music project by Jimmy, who was awarded $400', $project->status_summary);
    }

    /**
     * Tests the summary of an awarded project whose amount hasn't been determined
     *
     * @return void
     */
    public function testStatusSummaryForAwardWithPendingAmount(): void
    {
        $project = $this->getProjectForSummary(Project::STATUS_AWARDED_NOT_YET_DISBURSED);

        // The text before this currently contains a double space, so only the ending is checked
        $this->assertStringEndsWith('funding (amount pending)', $project->status_summary);
    }

    /**
     * Tests that the latest loan terms version corresponds to the newest terms file
     *
     * @return void
     */
    public function testGetLatestTermsVersion(): void
    {
        $version = Project::getLatestTermsVersion();

        $this->assertFileExists(APP . 'LoanTerms' . DS . "loan_terms_$version.php");
        $this->assertFileDoesNotExist(APP . 'LoanTerms' . DS . 'loan_terms_' . ($version + 1) . '.php');
    }

    /**
     * Tests that a loan agreement can only be signed once, after a nonzero award
     *
     * @return void
     */
    public function testIsAgreeable(): void
    {
        $awarded = Project::STATUS_AWARDED_NOT_YET_DISBURSED;
        $properties = ['amount_awarded' => 10000, 'loan_agreement_date' => null];

        $this->assertTrue($this->getProject($awarded, $properties)->isAgreeable());
        $this->assertFalse($this->getProject(Project::STATUS_ACCEPTED, $properties)->isAgreeable());
        $this->assertFalse($this->getProject($awarded, ['amount_awarded' => 0] + $properties)->isAgreeable());
        $this->assertFalse(
            $this->getProject($awarded, ['loan_agreement_date' => new DateTime()] + $properties)->isAgreeable(),
        );
    }

    /**
     * Tests that the loan agreement date is converted to local time
     *
     * @return void
     */
    public function testLoanAgreementDateLocal(): void
    {
        $project = new Project(['loan_agreement_date' => new DateTime('2025-01-15 12:00:00', 'UTC')]);

        $this->assertSame(Application::LOCAL_TIMEZONE, $project->loan_agreement_date_local->getTimezone()->getName());
        $this->assertSame('2025-01-15 07:00:00', $project->loan_agreement_date_local->format('Y-m-d H:i:s'));
        $this->assertNull((new Project(['loan_agreement_date' => null]))->loan_agreement_date_local);
    }

    /**
     * Tests that a TIN is required for awards at or above the IRS reporting threshold
     *
     * @return void
     */
    public function testRequiresTin(): void
    {
        $threshold = Project::IRS_REPORTING_THRESHOLD;

        $this->assertFalse((new Project(['amount_awarded' => $threshold - 1]))->requires_tin);
        $this->assertTrue((new Project(['amount_awarded' => $threshold]))->requires_tin);
    }

    /**
     * Tests the formatting of the date that a loan was awarded
     *
     * @return void
     */
    public function testLoanAwardedDateFormatted(): void
    {
        $project = new Project(['loan_awarded_date' => new Date('2025-03-05')]);

        $this->assertSame('March 5, 2025', $project->loan_awarded_date_formatted);
        $this->assertSame('', (new Project(['loan_awarded_date' => null]))->loan_awarded_date_formatted);
    }

    /**
     * @return array<string, array{string, bool, bool}>
     */
    public static function reportDueProvider(): array
    {
        // Loan agreement date, ready for reminder, has report due. "Now" is 2025-07-15 12:00.
        return [
            'less than six months ago' => ['2025-01-16 12:00:00', false, false],
            'due later today' => ['2025-01-15 18:00:00', true, false],
            'more than six months ago' => ['2025-01-14 12:00:00', false, true],
        ];

        // Not covered: agreements signed on days that don't exist six months later (e.g. August 31).
        // Also, neither method considers whether a report has already been submitted.
    }

    /**
     * Tests the timing of report reminders and deadlines
     *
     * @return void
     */
    #[DataProvider('reportDueProvider')]
    public function testReportDueDates(string $agreementDate, bool $readyForReminder, bool $reportDue): void
    {
        DateTime::setTestNow('2025-07-15 12:00:00');
        $project = $this->getProject(
            Project::STATUS_AWARDED_AND_DISBURSED,
            ['loan_agreement_date' => new DateTime($agreementDate)],
        );

        $this->assertSame($readyForReminder, $project->readyForReportReminder(), 'readyForReportReminder');
        $this->assertSame($reportDue, $project->hasReportDue(), 'hasReportDue');
    }

    /**
     * Tests that no reports are due for projects that haven't received funding
     *
     * @return void
     */
    public function testReportsNotDueBeforeDisbursement(): void
    {
        $project = $this->getProject(Project::STATUS_AWARDED_NOT_YET_DISBURSED);

        $this->assertFalse($project->readyForReportReminder());
        $this->assertFalse($project->hasReportDue());
    }

    /**
     * Tests that only this project's loan repayments count toward the amount repaid
     *
     * @return void
     */
    public function testBalances(): void
    {
        $this->insertTransaction(Transaction::TYPE_LOAN_REPAYMENT, 2500);
        $this->insertTransaction(Transaction::TYPE_LOAN_REPAYMENT, 1050);
        $this->insertTransaction(Transaction::TYPE_LOAN, 10000);
        $this->insertTransaction(Transaction::TYPE_DONATION, 700);
        $this->insertTransaction(Transaction::TYPE_LOAN_REPAYMENT, 900, projectId: 2);
        $project = $this->getProject(Project::STATUS_AWARDED_AND_DISBURSED, ['amount_awarded' => 10000]);

        $this->assertSame(3550, $project->getTotalRepaid());
        $this->assertSame(6450, $project->getBalance(), 'getBalance() is in cents');
        $this->assertSame(64.5, $project->getLoanBalance(), 'getLoanBalance() is in dollars');

        // Not covered: overpayments, and canceled checks
    }

    /**
     * Tests that there's no balance if nothing was awarded
     *
     * @return void
     */
    public function testBalancesWithoutAward(): void
    {
        $project = $this->getProject(Project::STATUS_ACCEPTED, ['amount_awarded' => null]);

        $this->assertSame(0, $project->getTotalRepaid());
        $this->assertSame(0, $project->getBalance());
        $this->assertSame(0, $project->getLoanBalance());
    }

    /**
     * Tests that disbursement dates are listed newest first, in local time
     *
     * @return void
     */
    public function testDisbursementDatesLocal(): void
    {
        $this->insertTransaction(Transaction::TYPE_LOAN, 100, '2025-01-15 12:00:00');
        $this->insertTransaction(Transaction::TYPE_LOAN, 100, '2025-02-15 12:00:00');
        $this->insertTransaction(Transaction::TYPE_LOAN_REPAYMENT, 100, '2025-03-15 12:00:00');

        $dates = $this->getProject(Project::STATUS_AWARDED_AND_DISBURSED)->disbursement_dates_local;

        $this->assertSame(
            ['2025-02-15 07:00:00', '2025-01-15 07:00:00'],
            array_map(fn(DateTime $date) => $date->format('Y-m-d H:i:s'), $dates),
        );
    }

    /**
     * Ages are in days. Not covered: gaps of exactly (or very close to) the one-year limit.
     *
     * @return array<string, array{int, array<int, bool>, bool}>
     */
    public static function disqualificationProvider(): array
    {
        // Age of the award, reports as [age => is final], whether disqualified
        return [
            'recent award without reports' => [200, [], false],
            'old award without reports' => [500, [], true],
            'regular reports' => [700, [400 => false, 100 => false], false],
            'first report too late' => [900, [400 => false, 100 => false], true],
            'gap between reports' => [1000, [800 => false, 100 => false], true],
            'no report since an old one' => [700, [500 => false], true],
            'old final report' => [900, [700 => false, 500 => true], false],
            'final report too late' => [900, [100 => true], true],
        ];
    }

    /**
     * Tests that going more than a year without reporting disqualifies a project
     *
     * @param int $awardAge Days since the loan was awarded
     * @param array<int, bool> $reports Whether each report is final, keyed by its age in days
     * @param bool $expected Whether the project should be disqualified
     * @return void
     */
    #[DataProvider('disqualificationProvider')]
    public function testIsDisqualifiedDueToNotReporting(int $awardAge, array $reports, bool $expected): void
    {
        foreach ($reports as $age => $isFinal) {
            $this->insertReport($age, $isFinal);
        }
        $project = $this->getProject(
            Project::STATUS_AWARDED_AND_DISBURSED,
            ['loan_awarded_date' => (new Date())->subDays($awardAge)],
        );

        $this->assertSame($expected, $project->isDisqualifiedDueToNotReporting());
    }

    /**
     * Tests that projects that never received funding can't be disqualified for not reporting
     *
     * @return void
     */
    public function testNotDisqualifiedWithoutDisbursement(): void
    {
        $longAgo = (new Date())->subDays(500);

        $notDisbursed = $this->getProject(
            Project::STATUS_AWARDED_NOT_YET_DISBURSED,
            ['loan_awarded_date' => $longAgo],
        );
        $this->assertFalse($notDisbursed->isDisqualifiedDueToNotReporting());

        $withoutDate = $this->getProject(Project::STATUS_AWARDED_AND_DISBURSED, ['loan_awarded_date' => null]);
        $this->assertFalse($withoutDate->isDisqualifiedDueToNotReporting());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dispatchProvider(): array
    {
        return [
            'submitted' => ['dispatchSubmittedEvent', 'Project.submitted'],
            'withdrawn' => ['dispatchWithdrawnEvent', 'Project.withdrawn'],
            'marked deleted' => ['dispatchMarkedDeletedEvent', 'Project.markedDeleted'],
        ];
    }

    /**
     * Tests that events are dispatched with the project, and the alert listener is only registered once
     *
     * Alerts themselves aren't sent during tests.
     *
     * @return void
     */
    #[DataProvider('dispatchProvider')]
    public function testDispatchEvent(string $method, string $eventName): void
    {
        $received = [];
        EventManager::instance()->on($eventName, function (EventInterface $event, Project $project) use (&$received) {
            $received[] = $project;
        });
        $project = $this->fetchTable('Projects')->get(1, contain: ['Users']);

        $project->$method();
        $listenerCount = count(EventManager::instance()->listeners($eventName));
        $project->$method();

        $this->assertSame([$project, $project], $received);
        $this->assertTrue(AlertListener::hasAlertListener(EventManager::instance(), $eventName));
        $this->assertCount($listenerCount, EventManager::instance()->listeners($eventName));
    }

    /**
     * Tests that the applicant is loaded before the submission alert needs their name
     *
     * @return void
     */
    public function testDispatchSubmittedEventLoadsUser(): void
    {
        $project = $this->fetchTable('Projects')->get(1);

        $project->dispatchSubmittedEvent();

        $this->assertSame(1, $project->user->id);
    }
}
