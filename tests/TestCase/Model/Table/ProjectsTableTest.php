<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\Note;
use App\Model\Entity\Nudge;
use App\Model\Entity\Project;
use App\Model\Table\ProjectsTable;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Event\EventList;
use Cake\Event\EventManager;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\ProjectsTable Test Case
 *
 * @uses \App\Model\Table\ProjectsTable
 */
class ProjectsTableTest extends TestCase
{
    use InsertRowTrait;
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Answers',
        'app.Categories',
        'app.FundingCycles',
        'app.Notes',
        'app.Nudges',
        'app.ProjectImages',
        'app.Projects',
        'app.Questions',
        'app.Reports',
        'app.Users',
        'app.Votes',
    ];

    private ProjectsTable $Projects;

    private const array VALID_DATA = [
        'accept_partial_payout' => true,
        'amount_requested' => 500,
        'check_name' => 'Applicant Name',
        'description' => 'Description',
        'title' => 'Title',
    ];

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\ProjectsTable $table */
        $table = $this->getTableLocator()->get('Projects');
        $this->Projects = $table;
        $this->loadRoutes();
    }

    /**
     * @param array<string, mixed> $data Values to change on the fixture project
     * @return void
     */
    private function updateFixtureProject(array $data): void
    {
        $this->Projects->updateAll($data, ['id' => 1]);
    }

    /**
     * @param string $finder Finder name
     * @param mixed ...$args Finder arguments
     * @return array<int> IDs of the projects found
     */
    private function findIds(string $finder, mixed ...$args): array
    {
        return $this->Projects->find($finder, ...$args)->all()->extract('id')->toList();
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [[], []],
            'blank required fields' => [
                ['check_name' => '', 'description' => '', 'title' => ''],
                ['check_name', 'description', 'title'],
            ],
            'too long' => [
                [
                    'address' => str_repeat('a', 51),
                    'check_name' => str_repeat('a', 51),
                    'description' => str_repeat('a', 2001),
                    'loan_agreement_signature' => str_repeat('a', 101),
                    'title' => str_repeat('a', 201),
                    'zipcode' => str_repeat('1', 11),
                ],
                ['address', 'check_name', 'description', 'loan_agreement_signature', 'title', 'zipcode'],
            ],
            'maximum request' => [['amount_requested' => Project::MAXIMUM_ALLOWED_REQUEST], []],
            'over the maximum request' => [
                ['amount_requested' => Project::MAXIMUM_ALLOWED_REQUEST + 1],
                ['amount_requested'],
            ],
            'minimum request' => [['amount_requested' => 1], []],
            'zero request' => [['amount_requested' => 0], ['amount_requested']],
            'negative request' => [['amount_requested' => -1], ['amount_requested']],
            'zero terms version' => [['loan_agreement_version' => 0], ['loan_agreement_version']],
            'wrong types' => [
                ['accept_partial_payout' => 'maybe', 'is_finalized' => 'maybe', 'is_repaid' => 'maybe'],
                ['accept_partial_payout', 'is_finalized', 'is_repaid'],
            ],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $overrides, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Projects, $overrides + self::VALID_DATA);
    }

    /**
     * Tests that browser line breaks don't count double toward the length limit
     *
     * @return void
     */
    public function testBeforeMarshalNormalizesLineBreaks(): void
    {
        $project = $this->Projects->newEntity(['description' => str_repeat("a\r\n", 1000)] + self::VALID_DATA);

        $this->assertSame([], $project->getErrors());
        $this->assertSame(str_repeat("a\n", 1000), $project->description);
    }

    /**
     * @return void
     */
    public function testBuildRulesRequiresAssociatedRecords(): void
    {
        $project = $this->Projects->get(1);
        $project->patch(['category_id' => 999, 'funding_cycle_id' => 999, 'user_id' => 999], ['guard' => false]);

        $this->assertFalse($this->Projects->save($project));
        $this->assertSame(['user_id', 'category_id', 'funding_cycle_id'], array_keys($project->getErrors()));
    }

    /**
     * @return void
     */
    public function testBuildRulesRequiresValidStatus(): void
    {
        $project = $this->Projects->get(1);
        $project->status_id = 999;

        $this->assertFalse($this->Projects->save($project));
        $this->assertSame(['status_id'], array_keys($project->getErrors()));
    }

    /**
     * @return array<string, array{int|null, bool}>
     */
    public static function amountAwardedProvider(): array
    {
        return [
            'no amount' => [null, false],
            'zero' => [0, false],
            'an amount' => [10000, true],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('amountAwardedProvider')]
    public function testBuildRulesRequiresAmountWhenAwarded(?int $amount, bool $expected): void
    {
        $project = $this->Projects->get(1);
        $project->status_id = Project::STATUS_AWARDED_NOT_YET_DISBURSED;
        $project->amount_awarded = $amount;

        $this->assertSame($expected, (bool)$this->Projects->save($project));
        $this->assertSame($expected ? [] : ['amount_awarded'], array_keys($project->getErrors()));
    }

    /**
     * Tests that the data needed by the application form is included, with images in order
     *
     * @return void
     */
    public function testGetForForm(): void
    {
        $firstImage = $this->insertRow('ProjectImages', ['filename' => 'first.jpg', 'project_id' => 1, 'weight' => 0]);

        $project = $this->Projects->getForForm(1);

        $this->assertCount(1, $project->answers);
        $this->assertSame(1, $project->funding_cycle->id);
        $this->assertSame([$firstImage, 1], array_column($project->images, 'id'));
    }

    /**
     * @return void
     */
    public function testGetForFormWithDeletedProject(): void
    {
        $this->updateFixtureProject(['status_id' => Project::STATUS_DELETED]);

        $this->assertNull($this->Projects->getForForm(1));
    }

    /**
     * Tests that the data needed to display a project is included, without internal notes
     *
     * @return void
     */
    public function testGetForViewing(): void
    {
        $message = $this->insertRow('Notes', [
            'body' => 'A message',
            'project_id' => 1,
            'type' => Note::TYPE_MESSAGE_TO_APPLICANT,
            'user_id' => 1,
        ]);

        $project = $this->Projects->getForViewing(1);

        $this->assertSame([$message], array_column($project->notes, 'id'));
        $this->assertSame([1], array_column($project->reports, 'id'));
        $this->assertCount(1, $project->answers);
        $this->assertCount(1, $project->images);
        $this->assertNotNull($project->category);
        $this->assertNotNull($project->funding_cycle);
        $this->assertNotNull($project->user);
    }

    /**
     * @return void
     */
    public function testGetNotDeleted(): void
    {
        $this->assertSame(1, $this->Projects->getNotDeleted(1)->id);
    }

    /**
     * @return void
     */
    public function testGetNotDeletedWithDeletedProject(): void
    {
        $this->updateFixtureProject(['status_id' => Project::STATUS_DELETED]);

        $this->expectException(RecordNotFoundException::class);
        $this->Projects->getNotDeleted(1);
    }

    /**
     * @return void
     */
    public function testFindNotDeleted(): void
    {
        $this->insertProject(['status_id' => Project::STATUS_DELETED]);

        $this->assertSame([1], $this->findIds('notDeleted'));
    }

    /**
     * Tests that only accepted projects in the specified cycle can be voted on
     *
     * @return void
     */
    public function testFindEligibleForVotingAndForVoting(): void
    {
        $cycleId = $this->insertCycle(['-30 days', '-20 days', '-10 days', '+10 days']);
        $second = $this->insertProject([
            'funding_cycle_id' => $cycleId,
            'status_id' => Project::STATUS_ACCEPTED,
            'title' => 'B',
        ]);
        $first = $this->insertProject([
            'funding_cycle_id' => $cycleId,
            'status_id' => Project::STATUS_ACCEPTED,
            'title' => 'A',
        ]);
        $this->insertProject(['funding_cycle_id' => $cycleId, 'status_id' => Project::STATUS_UNDER_REVIEW]);
        $this->insertProject(['status_id' => Project::STATUS_ACCEPTED]);

        $this->assertEqualsCanonicalizing(
            [$first, $second],
            $this->findIds('eligibleForVoting', funding_cycle_id: $cycleId),
        );
        $this->assertSame([$first, $second], $this->findIds('forVoting', funding_cycle_id: $cycleId));
    }

    /**
     * Tests that data for the voting app includes related records, but not private fields
     *
     * @return void
     */
    public function testFindForVotingFields(): void
    {
        $this->updateFixtureProject(['status_id' => Project::STATUS_ACCEPTED]);

        $project = $this->Projects->find('forVoting', funding_cycle_id: 1)->firstOrFail();

        $this->assertNull($project->address);
        $this->assertNull($project->tin);
        $this->assertNull($project->user->email);
        $this->assertNull($project->user->phone);
        $this->assertSame('Unverified User', $project->user->name);
        $this->assertNotEmpty($project->answers[0]->question->question);
        $this->assertCount(1, $project->images);
        $this->assertSame(1, $project->category->id);
        $this->assertSame(1, $project->funding_cycle->id);
    }

    /**
     * @return void
     */
    public function testFindNotFinalized(): void
    {
        $this->insertProject(['is_finalized' => true]);

        $this->assertSame([1], $this->findIds('notFinalized'));
    }

    /**
     * @return void
     */
    public function testFindLoanRecipientsAndWithOutstandingLoan(): void
    {
        $unpaid = $this->insertProject(['status_id' => Project::STATUS_AWARDED_AND_DISBURSED]);
        $repaid = $this->insertProject(['is_repaid' => true, 'status_id' => Project::STATUS_AWARDED_AND_DISBURSED]);
        $this->insertProject(['status_id' => Project::STATUS_AWARDED_NOT_YET_DISBURSED]);

        $this->assertEqualsCanonicalizing([$unpaid, $repaid], $this->findIds('loanRecipients'));
        $this->assertSame([$unpaid], $this->findIds('withOutstandingLoan'));
    }

    /**
     * @return array<string, array{int, int, string|null}>
     */
    public static function statusEventProvider(): array
    {
        return [
            'submitted' => [Project::STATUS_DRAFT, Project::STATUS_UNDER_REVIEW, 'Project.submitted'],
            'withdrawn' => [Project::STATUS_UNDER_REVIEW, Project::STATUS_WITHDRAWN, 'Project.withdrawn'],
            'saved without changing status' => [Project::STATUS_UNDER_REVIEW, Project::STATUS_UNDER_REVIEW, null],
            'accepted' => [Project::STATUS_UNDER_REVIEW, Project::STATUS_ACCEPTED, null],
        ];
    }

    /**
     * Tests the events dispatched when saving changes a project's status
     *
     * @return void
     */
    #[DataProvider('statusEventProvider')]
    public function testAfterSave(int $oldStatus, int $newStatus, ?string $expectedEvent): void
    {
        $this->updateFixtureProject(['status_id' => $oldStatus]);
        $project = $this->Projects->get(1);
        EventManager::instance()->setEventList(new EventList());

        $project->status_id = $newStatus;
        $project->title = 'Changed';
        $this->Projects->saveOrFail($project);

        foreach (['Project.submitted', 'Project.withdrawn'] as $event) {
            $this->assertSame(
                $event === $expectedEvent,
                EventManager::instance()->getEventList()->hasEvent($event),
                $event,
            );
        }
    }

    /**
     * Tests that projects created as already submitted also count as submissions
     *
     * @return void
     */
    public function testAfterSaveWithNewSubmission(): void
    {
        $project = $this->Projects->newEmptyEntity();
        $project->patch(self::VALID_DATA + [
            'category_id' => 1,
            'funding_cycle_id' => 1,
            'status_id' => Project::STATUS_UNDER_REVIEW,
            'user_id' => 1,
        ], ['guard' => false]);
        EventManager::instance()->setEventList(new EventList());

        $this->Projects->saveOrFail($project);

        $this->assertEventFired('Project.submitted');
    }

    /**
     * @return array<string, array{int, int, bool}>
     */
    public static function updateStatusProvider(): array
    {
        return [
            'allowed change' => [Project::STATUS_UNDER_REVIEW, Project::STATUS_ACCEPTED, true],
            'no change' => [Project::STATUS_REJECTED, Project::STATUS_REJECTED, true],
            'disallowed change' => [Project::STATUS_REJECTED, Project::STATUS_ACCEPTED, false],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('updateStatusProvider')]
    public function testUpdateStatus(int $oldStatus, int $newStatus, bool $expected): void
    {
        $this->updateFixtureProject(['status_id' => $oldStatus]);

        $this->assertSame($expected, $this->Projects->updateStatus(1, $newStatus));
        $this->assertSame($expected ? $newStatus : $oldStatus, $this->Projects->get(1)->status_id);
    }

    /**
     * @return void
     */
    public function testMarkDeleted(): void
    {
        $this->updateFixtureProject(['status_id' => Project::STATUS_DRAFT]);
        $project = $this->Projects->get(1);
        EventManager::instance()->setEventList(new EventList());

        $this->assertTrue($this->Projects->markDeleted($project));
        $this->assertSame(Project::STATUS_DELETED, $this->Projects->get(1)->status_id);
        $this->assertEventFired('Project.markedDeleted');
    }

    /**
     * @return void
     */
    public function testMarkDeletedWhenNotAllowed(): void
    {
        $project = $this->Projects->get(1);
        EventManager::instance()->setEventList(new EventList());

        $this->assertFalse($this->Projects->markDeleted($project));
        $this->assertSame(Project::STATUS_UNDER_REVIEW, $this->Projects->get(1)->status_id);
        $this->assertFalse(EventManager::instance()->getEventList()->hasEvent('Project.markedDeleted'));
    }

    /**
     * Tests that the award date can be set once, but not changed afterward
     *
     * @return void
     */
    public function testSetProjectAwardedDate(): void
    {
        $this->Projects->setProjectAwardedDate(1, new Date('2025-01-15'));
        $this->assertSame('2025-01-15', $this->Projects->get(1)->loan_awarded_date->format('Y-m-d'));

        $this->Projects->setProjectAwardedDate(1, new Date('2025-02-20'));
        $this->assertSame('2025-01-15', $this->Projects->get(1)->loan_awarded_date->format('Y-m-d'));
    }

    /**
     * @return void
     */
    public function testSetProjectAsFinalized(): void
    {
        $this->Projects->setProjectAsFinalized(1);

        $this->assertTrue($this->Projects->get(1)->is_finalized);
    }

    /**
     * @return array<string, array{int, bool, bool, bool}>
     */
    public static function userProjectProvider(): array
    {
        // Status, whether finalized, has pending or awarded loans, has reportable projects
        return [
            'under review' => [Project::STATUS_UNDER_REVIEW, false, false, false],
            'awaiting disbursement' => [Project::STATUS_AWARDED_NOT_YET_DISBURSED, false, true, false],
            'disbursed' => [Project::STATUS_AWARDED_AND_DISBURSED, false, true, true],
            'disbursed and finalized' => [Project::STATUS_AWARDED_AND_DISBURSED, true, true, false],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('userProjectProvider')]
    public function testUserProjectChecks(int $status, bool $isFinalized, bool $hasLoans, bool $isReportable): void
    {
        $this->updateFixtureProject(['is_finalized' => $isFinalized, 'status_id' => $status]);

        $this->assertTrue($this->Projects->userHasProjects(1));
        $this->assertSame($hasLoans, $this->Projects->userHasPendingOrAwardedLoans(1));
        $this->assertSame($isReportable, $this->Projects->userHasReportableProjects(1));
        $this->assertSame($isReportable ? [1] : [], $this->findIds('reportableForUser', userId: 1));
    }

    /**
     * Tests that other users' projects and deleted projects don't count
     *
     * @return void
     */
    public function testUserHasProjectsWithoutAny(): void
    {
        $this->assertFalse($this->Projects->userHasProjects(2));

        $this->updateFixtureProject(['status_id' => Project::STATUS_DELETED]);
        $this->assertFalse($this->Projects->userHasProjects(1));
    }

    /**
     * Tests excluding projects that have recently been sent any of the specified nudges
     *
     * @return void
     */
    public function testFindWithoutRecentNudge(): void
    {
        $this->getTableLocator()->get('Nudges')->deleteAll([]);
        $recent = $this->insertProject();
        $old = $this->insertProject();
        $nudges = [
            [$recent, new DateTime('-1 week')],
            [$old, new DateTime('-2 months')],
        ];
        foreach ($nudges as [$projectId, $created]) {
            $this->insertRow('Nudges', [
                'created' => $created,
                'project_id' => $projectId,
                'type' => Nudge::TYPE_REPORT_DUE,
                'user_id' => 1,
            ]);
        }

        $this->assertEqualsCanonicalizing(
            [1, $old],
            $this->findIds('withoutRecentNudge', nudgeType: Nudge::TYPE_REPORT_DUE, threshold: '-1 month'),
        );
        $this->assertEqualsCanonicalizing(
            [1, $recent, $old],
            $this->findIds('withoutRecentNudge', nudgeType: [Nudge::TYPE_VOTE_START], threshold: '-1 month'),
        );
    }

    /**
     * Tests excluding projects that have ever been sent any of the specified nudges
     *
     * @return void
     */
    public function testFindWithoutNudge(): void
    {
        // The fixture project has been sent a report reminder
        $other = $this->insertProject();

        $this->assertSame([$other], $this->findIds('withoutNudge', nudgeType: Nudge::TYPE_REPORT_REMINDER));
        $this->assertEqualsCanonicalizing(
            [1, $other],
            $this->findIds('withoutNudge', nudgeType: [Nudge::TYPE_VOTE_START]),
        );
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function missingFinderOptionProvider(): array
    {
        return [
            'withoutRecentNudge without a type' => ['withoutRecentNudge', ['threshold' => '-1 month']],
            'withoutRecentNudge without a threshold' => ['withoutRecentNudge', ['nudgeType' => 1]],
            'withoutNudge without a type' => ['withoutNudge', ['unrelated' => true]],
            'withoutRecentReports without a threshold' => ['withoutRecentReports', ['unrelated' => true]],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('missingFinderOptionProvider')]
    public function testFindersRequireOptions(string $finder, array $options): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->Projects->find($finder, ...$options)->all();
    }

    /**
     * @return void
     */
    public function testFindWithoutRecentReports(): void
    {
        // The fixture project's only report is old
        $recent = $this->insertProject();
        $this->insertRow('Reports', [
            'body' => 'A report',
            'created' => new DateTime('-1 week'),
            'project_id' => $recent,
            'user_id' => 1,
        ]);

        $this->assertSame([1], $this->findIds('withoutRecentReports', threshold: '-1 month'));
    }

    /**
     * Tests finding projects with old loans and no recent reports
     *
     * @return void
     */
    public function testFindWithReportAlmostDue(): void
    {
        $due = $this->insertProject(['loan_awarded_date' => new Date('-12 months')]);
        $this->insertProject(['loan_awarded_date' => new Date('-10 months')]);
        $reported = $this->insertProject(['loan_awarded_date' => new Date('-12 months')]);
        $this->insertRow('Reports', [
            'body' => 'A report',
            'created' => new DateTime('-1 month'),
            'project_id' => $reported,
            'user_id' => 1,
        ]);

        $this->assertSame([$due], $this->findIds('withReportAlmostDue'));
    }

    /**
     * Tests that projects whose report deadline has passed are excluded
     *
     * @return void
     */
    public function testFindWithReportDeadlineNotPassed(): void
    {
        // The fixture project's only report is old
        $this->getTableLocator()->get('Reports')->updateAll(['created' => new DateTime('-3 years')], []);
        $upcoming = $this->insertProject(['loan_awarded_date' => new Date('-11 months')]);
        $this->insertProject(['loan_awarded_date' => new Date('-13 months')]);
        $reportUpcoming = $this->insertProject(['loan_awarded_date' => new Date('-3 years')]);
        $this->insertRow('Reports', [
            'body' => 'A report',
            'created' => new DateTime('-11 months -2 weeks'),
            'project_id' => $reportUpcoming,
            'user_id' => 1,
        ]);
        $reportPassed = $this->insertProject(['loan_awarded_date' => new Date('-3 years')]);
        $this->insertRow('Reports', [
            'body' => 'A report',
            'created' => new DateTime('-13 months'),
            'project_id' => $reportPassed,
            'user_id' => 1,
        ]);

        $this->assertEqualsCanonicalizing([$upcoming, $reportUpcoming], $this->findIds('withReportDeadlineNotPassed'));
    }

    /**
     * Tests that recent unpaid loans are returned, most recent first
     *
     * @return void
     */
    public function testFindAwardedInLastYearAndUnpaid(): void
    {
        $disbursed = ['status_id' => Project::STATUS_AWARDED_AND_DISBURSED];
        $older = $this->insertProject($disbursed + ['loan_awarded_date' => new Date('-11 months')]);
        $newer = $this->insertProject($disbursed + ['loan_awarded_date' => new Date('-1 month')]);
        $this->insertProject($disbursed + ['loan_awarded_date' => new Date('-13 months')]);
        $this->insertProject($disbursed + ['is_repaid' => true, 'loan_awarded_date' => new Date('-1 month')]);
        $this->insertProject(['loan_awarded_date' => new Date('-1 month')]);

        $this->assertSame([$newer, $older], $this->findIds('awardedInLastYearAndUnpaid'));
    }

    /**
     * Tests that either a recent loan or a recent report counts as activity
     *
     * @return void
     */
    public function testFindWithActivityInLastTwoYears(): void
    {
        // The fixture project has neither
        $this->getTableLocator()->get('Reports')->updateAll(['created' => new DateTime('-3 years')], []);
        $recentLoan = $this->insertProject(['loan_awarded_date' => new Date('-1 year')]);
        $recentReport = $this->insertProject(['loan_awarded_date' => new Date('-3 years')]);
        $this->insertProject(['loan_awarded_date' => new Date('-3 years')]);
        $this->insertRow('Reports', [
            'body' => 'A report',
            'created' => new DateTime('-1 year'),
            'project_id' => $recentReport,
            'user_id' => 1,
        ]);

        $this->assertEqualsCanonicalizing([$recentLoan, $recentReport], $this->findIds('withActivityInLastTwoYears'));
    }
}
