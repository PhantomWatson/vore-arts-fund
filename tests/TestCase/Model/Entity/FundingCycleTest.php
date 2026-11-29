<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Application;
use App\Model\Entity\FundingCycle;
use App\Model\Entity\Project;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Entity\FundingCycle Test Case
 *
 * The period checks compare against `new \DateTime()`, which DateTime::setTestNow() doesn't affect,
 * so these tests use dates relative to the actual current time.
 *
 * Not covered: the exact moments at which periods begin and end.
 *
 * @uses \App\Model\Entity\FundingCycle
 */
class FundingCycleTest extends TestCase
{
    /**
     * Offsets from now (application begin, application end, vote begin, vote end) for each phase of a cycle
     */
    private const array PHASES = [
        'before applications' => ['+10 days', '+20 days', '+30 days', '+40 days'],
        'applying' => ['-10 days', '+10 days', '+20 days', '+30 days'],
        'before voting' => ['-20 days', '-10 days', '+10 days', '+20 days'],
        'voting' => ['-30 days', '-20 days', '-10 days', '+10 days'],
        'after voting' => ['-40 days', '-30 days', '-20 days', '-10 days'],
    ];

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->loadRoutes();
    }

    /**
     * @param string $phase Key in self::PHASES
     * @return \App\Model\Entity\FundingCycle
     */
    private function getCycleInPhase(string $phase): FundingCycle
    {
        [$applicationBegin, $applicationEnd, $voteBegin, $voteEnd] = self::PHASES[$phase];

        return new FundingCycle([
            'application_begin' => new DateTime($applicationBegin),
            'application_end' => new DateTime($applicationEnd),
            'is_finalized' => false,
            'vote_begin' => new DateTime($voteBegin),
            'vote_end' => new DateTime($voteEnd),
        ]);
    }

    /**
     * @return array<string, array{string, bool, bool, bool, bool, bool}>
     */
    public static function phaseProvider(): array
    {
        // Phase, awaiting applications, applying, awaiting voting, voting, voting passed
        return [
            'before applications' => ['before applications', true, false, true, false, false],
            'applying' => ['applying', false, true, true, false, false],
            'before voting' => ['before voting', false, false, true, false, false],
            'voting' => ['voting', false, false, false, true, false],
            'after voting' => ['after voting', false, false, false, false, true],
        ];
    }

    /**
     * Tests the methods that determine which phase a funding cycle is in
     *
     * @return void
     */
    #[DataProvider('phaseProvider')]
    public function testPhaseChecks(
        string $phase,
        bool $awaitingApplications,
        bool $applying,
        bool $awaitingVoting,
        bool $voting,
        bool $votingPassed,
    ): void {
        $cycle = $this->getCycleInPhase($phase);

        $this->assertSame($awaitingApplications, $cycle->awaitingApplicationPeriod(), 'awaitingApplicationPeriod');
        $this->assertSame($applying, $cycle->isCurrentlyApplying(), 'isCurrentlyApplying');
        $this->assertSame($awaitingVoting, $cycle->awaitingVotingPeriod(), 'awaitingVotingPeriod');
        $this->assertSame($voting, $cycle->isCurrentlyVoting(), 'isCurrentlyVoting');
        $this->assertSame($votingPassed, $cycle->votingHasPassed(), 'votingHasPassed');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function statusDescriptionProvider(): array
    {
        return [
            'before applications' => ['before applications', 'Not taking applications until '],
            'applying' => ['applying', 'Currently accepting applications'],
            'before voting' => ['before voting', 'Awaiting the start of voting on '],
            'voting' => ['voting', 'Voting currently underway'],
            'after voting' => ['after voting', 'Voting concluded and results being processed'],
        ];
    }

    /**
     * Tests the status description for each phase
     *
     * @return void
     */
    #[DataProvider('statusDescriptionProvider')]
    public function testGetStatusDescription(string $phase, string $expected): void
    {
        $this->assertStringStartsWith($expected, $this->getCycleInPhase($phase)->getStatusDescription());
    }

    /**
     * Tests that finalized cycles are described as concluded, regardless of their dates
     *
     * @return void
     */
    public function testGetStatusDescriptionWhenFinalized(): void
    {
        $cycle = $this->getCycleInPhase('applying');
        $cycle->is_finalized = true;

        $this->assertSame('Concluded', $cycle->getStatusDescription());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function statusLinkProvider(): array
    {
        return [
            'applying' => ['applying', '<a href="/apply">Currently accepting applications</a>'],
            'voting' => ['voting', '<a href="/vote">Voting currently underway</a>'],
        ];
    }

    /**
     * Tests that links can be included in status descriptions
     *
     * @return void
     */
    #[DataProvider('statusLinkProvider')]
    public function testGetStatusDescriptionWithLinks(string $phase, string $expected): void
    {
        $this->assertSame($expected, $this->getCycleInPhase($phase)->getStatusDescription(true));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function votingDispositionProvider(): array
    {
        return [
            'before voting' => ['before voting', 'Voting will begin on '],
            'voting' => ['voting', 'Voting is underway and will end on '],
            'after voting' => ['after voting', 'Voting ended on '],
        ];
    }

    /**
     * Tests the description of the voting period
     *
     * @return void
     */
    #[DataProvider('votingDispositionProvider')]
    public function testGetVotingDispositionDescription(string $phase, string $expected): void
    {
        $this->assertStringStartsWith($expected, $this->getCycleInPhase($phase)->getVotingDispositionDescription());
    }

    /**
     * Tests that a cycle is named for the month one week after voting ends
     *
     * @return void
     */
    public function testName(): void
    {
        $cycle = new FundingCycle(['vote_end' => new DateTime('2025-01-28 12:00:00')]);

        $this->assertSame('February 2025', $cycle->name);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function dateFieldProvider(): array
    {
        return [
            'application_begin' => ['application_begin'],
            'application_end' => ['application_end'],
            'resubmit_deadline' => ['resubmit_deadline'],
            'vote_begin' => ['vote_begin'],
            'vote_end' => ['vote_end'],
        ];
    }

    /**
     * Tests that each date has a counterpart in the local time zone
     *
     * @return void
     */
    #[DataProvider('dateFieldProvider')]
    public function testLocalDates(string $field): void
    {
        $cycle = new FundingCycle([$field => new DateTime('2025-01-15 12:00:00', 'UTC')]);
        $local = $cycle->get($field . '_local');

        $this->assertSame(Application::LOCAL_TIMEZONE, $local->getTimezone()->getName());
        $this->assertSame('2025-01-15 07:00:00', $local->format('Y-m-d H:i:s'));
    }

    /**
     * Tests that local dates are null when the corresponding date is not set
     *
     * @return void
     */
    #[DataProvider('dateFieldProvider')]
    public function testLocalDatesWhenNotSet(string $field): void
    {
        $cycle = new FundingCycle([$field => null]);

        $this->assertNull($cycle->get($field . '_local'));
    }

    /**
     * Tests the formatting of the available funding, which is stored in dollars
     *
     * @return void
     */
    public function testFundingAvailableFormatted(): void
    {
        $cycle = new FundingCycle(['funding_available' => 12500]);

        $this->assertSame('$12,500', $cycle->funding_available_formatted);
    }

    /**
     * Tests the placeholder shown when the available funding is unknown
     *
     * @return void
     */
    public function testFundingAvailableFormattedWhenNotSet(): void
    {
        $cycle = new FundingCycle(['funding_available' => null]);

        // A value of zero is also described this way. Not covered, in case that's not intentional.
        $this->assertSame('Not yet determined', $cycle->funding_available_formatted);
    }

    /**
     * Tests that projects are counted according to how far they progressed
     *
     * @return void
     */
    public function testGetProjectsSummary(): void
    {
        // One project in every status
        $projects = array_map(
            fn(int $statusId) => new Project(['status_id' => $statusId]),
            array_keys(Project::getStatuses()),
        );
        $cycle = new FundingCycle(['projects' => $projects]);

        // Drafts, withdrawn applications, and deleted applications aren't counted at all
        $this->assertSame(
            ['submitted' => 7, 'accepted' => 4, 'awarded' => 2],
            $cycle->getProjectsSummary(),
        );
    }

    /**
     * Tests that there's no summary without any projects
     *
     * @return void
     */
    public function testGetProjectsSummaryWithoutProjects(): void
    {
        $this->assertNull(new FundingCycle(['projects' => []])->getProjectsSummary());
    }
}
