<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\FundingCycle;
use App\Model\Entity\Project;
use App\Model\Table\FundingCyclesTable;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\FundingCyclesTable Test Case
 *
 * The finders compare against the actual current time, so these tests use dates relative to it.
 *
 * Not covered:
 * - A period that completely surrounds another cycle\x27s period. The overlap rules only check whether either end of a
 *   period falls within another, so they appear to allow this.
 * - Changing only one date of a pair when updating a cycle. The date comparisons expect both to be in the data, so
 *   valid changes are rejected.
 *
 * @uses \App\Model\Table\FundingCyclesTable
 */
class FundingCyclesTableTest extends TestCase
{
    use InsertRowTrait;
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Categories',
        'app.FundingCycles',
        'app.Projects',
        'app.Users',
    ];

    private FundingCyclesTable $FundingCycles;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\FundingCyclesTable $table */
        $table = $this->getTableLocator()->get('FundingCycles');
        $this->FundingCycles = $table;
    }

    private const array VALID_DATA = [
        'application_begin' => '2030-01-01 00:00:00',
        'application_end' => '2030-02-01 00:00:00',
        'funding_available' => 1000,
        'resubmit_deadline' => '2030-02-15 00:00:00',
        'vote_begin' => '2030-03-01 00:00:00',
        'vote_end' => '2030-04-01 00:00:00',
    ];

    /**
     * Cycles in each phase: application begin and end, then vote begin and end
     */
    private const array PHASES = [
        'upcoming' => ['+10 days', '+20 days', '+30 days', '+40 days'],
        'applying' => ['-10 days', '+10 days', '+20 days', '+30 days'],
        'before voting' => ['-20 days', '-10 days', '+10 days', '+20 days'],
        'voting' => ['-30 days', '-20 days', '-10 days', '+10 days'],
        'past' => ['-40 days', '-30 days', '-20 days', '-10 days'],
    ];

    /**
     * @var array<string, int> Cycle IDs, keyed by phase
     */
    private array $cycleIds = [];

    /**
     * Replaces the fixture cycle with one cycle in each phase
     *
     * @return void
     */
    private function insertCyclesInEachPhase(): void
    {
        $this->FundingCycles->deleteAll([]);
        // Inserted out of order, so that sorting can be tested
        foreach (['voting', 'upcoming', 'past', 'applying', 'before voting'] as $phase) {
            $this->cycleIds[$phase] = $this->insertCycle(self::PHASES[$phase]);
        }
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [[], []],
            'applications end before they begin' => [
                ['application_begin' => '2030-02-02 00:00:00'],
                ['application_begin', 'application_end'],
            ],
            'voting ends before it begins' => [
                ['vote_end' => '2030-02-20 00:00:00'],
                ['vote_begin', 'vote_end'],
            ],
            'resubmit deadline before applications end' => [
                ['resubmit_deadline' => '2030-01-15 00:00:00'],
                ['resubmit_deadline'],
            ],
            'resubmit deadline after voting begins' => [
                ['resubmit_deadline' => '2030-03-15 00:00:00'],
                ['resubmit_deadline'],
            ],
            'wrong types' => [
                ['funding_available' => 'lots', 'is_finalized' => 'maybe'],
                ['funding_available', 'is_finalized'],
            ],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $overrides, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->FundingCycles, $overrides + self::VALID_DATA);
    }

    /**
     * @return array<string, array{array<string, string>, array<string>}>
     */
    public static function overlapProvider(): array
    {
        // The existing cycle has the dates in self::VALID_DATA
        $separate = [
            'application_begin' => '2031-01-01 00:00:00',
            'application_end' => '2031-02-01 00:00:00',
            'vote_begin' => '2031-03-01 00:00:00',
            'vote_end' => '2031-04-01 00:00:00',
        ];

        return [
            'no overlap' => [$separate, []],
            'applications overlap' => [
                ['application_begin' => '2030-01-15 00:00:00'] + $separate,
                ['application_begin'],
            ],
            'voting overlaps' => [['vote_begin' => '2030-03-15 00:00:00'] + $separate, ['vote_begin']],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('overlapProvider')]
    public function testBuildRules(array $dates, array $expectedFields): void
    {
        Configure::write('allowCycleOverlap', false);
        $this->insertRow('FundingCycles', self::VALID_DATA);
        $cycle = $this->FundingCycles->newEmptyEntity();
        $cycle->patch(array_map(fn(string $date) => new DateTime($date), $dates), ['guard' => false]);

        $this->assertSame($expectedFields === [], (bool)$this->FundingCycles->checkRules($cycle));
        $this->assertSame($expectedFields, array_keys($cycle->getErrors()));
    }

    /**
     * @return void
     */
    public function testBuildRulesWhenOverlapIsAllowed(): void
    {
        Configure::write('allowCycleOverlap', true);
        $cycle = $this->FundingCycles->get(1);
        $copy = $this->FundingCycles->newEmptyEntity();
        $copy->patch(
            $cycle->extract(['application_begin', 'application_end', 'vote_begin', 'vote_end']),
            ['guard' => false],
        );

        $this->assertNotFalse($this->FundingCycles->checkRules($copy));
    }

    /**
     * @return void
     */
    public function testBuildRulesDoesntCompareCycleWithItself(): void
    {
        Configure::write('allowCycleOverlap', false);

        $this->assertNotFalse($this->FundingCycles->checkRules($this->FundingCycles->get(1), 'update'));
    }

    /**
     * @return array<string, array{string, array<string>, array<string>}>
     */
    public static function finderProvider(): array
    {
        // Each case has the finder, the phases expected to be returned, and the phases whose cycles are finalized
        return [
            'current' => ['current', ['applying', 'before voting', 'voting', 'past'], []],
            'current excludes finalized cycles' => ['current', ['applying', 'before voting', 'voting'], ['past']],
            'currentApplying' => ['currentApplying', ['applying'], []],
            'future' => ['future', ['upcoming'], []],
            'past with nothing finalized' => ['past', [], []],
            'past' => ['past', ['past'], ['past']],
            'past includes any finalized cycle' => ['past', ['voting', 'past'], ['voting', 'past']],
            'currentAndFuture' => ['currentAndFuture', ['upcoming', 'applying', 'before voting', 'voting'], []],
            'currentVoting' => ['currentVoting', ['voting'], []],
            'needsAwarding' => ['needsAwarding', ['past'], []],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('finderProvider')]
    public function testFinders(string $finder, array $expectedPhases, array $finalizedPhases): void
    {
        $this->insertCyclesInEachPhase();
        $finalizedIds = array_map(fn(string $phase) => $this->cycleIds[$phase], $finalizedPhases);
        if ($finalizedIds) {
            $this->FundingCycles->updateAll(['is_finalized' => true], ['id IN' => $finalizedIds]);
        }

        $ids = $this->FundingCycles->find($finder)->all()->extract('id')->toList();

        $this->assertEqualsCanonicalizing(
            array_map(fn(string $phase) => $this->cycleIds[$phase], $expectedPhases),
            $ids,
        );
    }

    /**
     * @return void
     */
    public function testFindNeedsAwardingExcludesFinalizedCycles(): void
    {
        $this->insertCyclesInEachPhase();
        $this->FundingCycles->updateAll(['is_finalized' => true], []);

        $this->assertSame(0, $this->FundingCycles->find('needsAwarding')->count());
    }

    /**
     * @return array<string, array{string, array<string>}>
     */
    public static function orderedFinderProvider(): array
    {
        // Ordered finders and the phases they're expected to return, in order
        $byApplicationEnd = ['past', 'voting', 'before voting', 'applying', 'upcoming'];

        return [
            'orderedAsc' => ['orderedAsc', $byApplicationEnd],
            'orderedDesc' => ['orderedDesc', array_reverse($byApplicationEnd)],
            'nextApplying' => ['nextApplying', ['applying', 'upcoming']],
            'nextVoting' => ['nextVoting', ['before voting', 'applying', 'upcoming']],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('orderedFinderProvider')]
    public function testOrderedFinders(string $finder, array $expectedPhases): void
    {
        $this->insertCyclesInEachPhase();

        $ids = $this->FundingCycles->find($finder)->all()->extract('id')->toList();

        $this->assertSame(array_map(fn(string $phase) => $this->cycleIds[$phase], $expectedPhases), $ids);
    }

    /**
     * @return void
     */
    public function testFindVotingBeganToday(): void
    {
        $today = $this->insertCycle(['-30 days', '-20 days', '-1 hour', '+10 days']);
        $this->insertCycle(['-30 days', '-20 days', '-2 days', '+10 days']);
        $this->insertCycle(['-30 days', '-20 days', '+1 hour', '+10 days']);

        $ids = $this->FundingCycles->find('votingBeganToday')->all()->extract('id')->toList();

        $this->assertSame([$today], $ids);
    }

    /**
     * Tests that only projects eligible for voting are counted
     *
     * @return void
     */
    public function testGetCurrentVotingInfo(): void
    {
        $this->insertCyclesInEachPhase();
        $cycleId = $this->cycleIds['voting'];
        $this->insertProject(['funding_cycle_id' => $cycleId, 'status_id' => Project::STATUS_ACCEPTED]);
        $this->insertProject(['funding_cycle_id' => $cycleId, 'status_id' => Project::STATUS_UNDER_REVIEW]);

        $info = $this->FundingCycles->getCurrentVotingInfo();

        $this->assertSame($cycleId, $info['cycle']->id);
        $this->assertSame(1, $info['projectCount']);
    }

    /**
     * @return void
     */
    public function testGetCurrentVotingInfoOutsideVotingPeriod(): void
    {
        $this->assertNull($this->FundingCycles->getCurrentVotingInfo());
    }

    /**
     * @return void
     */
    public function testGroupCycles(): void
    {
        $this->insertCyclesInEachPhase();

        $groups = FundingCyclesTable::groupCycles($this->FundingCycles->find()->all());

        $ids = array_map(
            fn(array $cycles) => array_map(fn(FundingCycle $cycle) => $cycle->id, $cycles),
            $groups,
        );
        $this->assertSame([$this->cycleIds['applying']], $ids[FundingCyclesTable::GROUP_APPLYING]);
        $this->assertSame([$this->cycleIds['voting']], $ids[FundingCyclesTable::GROUP_VOTING]);
        $this->assertSame([$this->cycleIds['past']], $ids[FundingCyclesTable::GROUP_PAST]);
        $this->assertSame([$this->cycleIds['upcoming']], $ids[FundingCyclesTable::GROUP_UPCOMING]);
        $this->assertSame([$this->cycleIds['before voting']], $ids[FundingCyclesTable::GROUP_AWAITING_VOTING]);
    }

    /**
     * Tests that every group is present, in display order, even when empty
     *
     * @return void
     */
    public function testGroupCyclesWithoutCycles(): void
    {
        $this->assertSame(
            [
                FundingCyclesTable::GROUP_UPCOMING => null,
                FundingCyclesTable::GROUP_APPLYING => null,
                FundingCyclesTable::GROUP_AWAITING_VOTING => null,
                FundingCyclesTable::GROUP_VOTING => null,
                FundingCyclesTable::GROUP_PAST => null,
            ],
            FundingCyclesTable::groupCycles([]),
        );
    }
}
