<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\VotesTable;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\VotesTable Test Case
 *
 * @uses \App\Model\Table\VotesTable
 */
class VotesTableTest extends TestCase
{
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Categories',
        'app.FundingCycles',
        'app.Projects',
        'app.Users',
        'app.Votes',
    ];

    private VotesTable $Votes;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\VotesTable $table */
        $table = $this->getTableLocator()->get('Votes');
        $this->Votes = $table;
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [['weight' => 0.5], []],
            'missing weight' => [[], ['weight']],
            'non-numeric weight' => [['weight' => 'heavy'], ['weight']],
            'maximum weight' => [['weight' => 1], []],
            'smallest stored weight' => [['weight' => 0.001], []],
            'zero weight' => [['weight' => 0], ['weight']],
            'negative weight' => [['weight' => -0.5], ['weight']],
            'weight over the maximum' => [['weight' => 1.001], ['weight']],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $data, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Votes, $data);
    }

    /**
     * @return void
     */
    public function testBuildRules(): void
    {
        $vote = $this->Votes->newEmptyEntity();
        $vote->patch(
            ['funding_cycle_id' => 999, 'project_id' => 999, 'user_id' => 999, 'weight' => 1],
            ['guard' => false],
        );

        $this->assertFalse($this->Votes->save($vote));
        $this->assertSame(['user_id', 'project_id', 'funding_cycle_id'], array_keys($vote->getErrors()));
    }

    /**
     * @return array<string, array{int, int, bool}>
     */
    public static function hasVotedProvider(): array
    {
        return [
            'voted in this cycle' => [1, 1, true],
            'other user' => [2, 1, false],
            'other cycle' => [1, 2, false],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('hasVotedProvider')]
    public function testHasVoted(int $userId, int $cycleId, bool $expected): void
    {
        $this->assertSame($expected, $this->Votes->hasVoted($userId, $cycleId));
    }
}
