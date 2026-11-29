<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\Nudge;
use App\Model\Table\NudgesTable;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\NudgesTable Test Case
 *
 * Not covered: how addNudge() reports a failure to save. See the comment on testAddNudge().
 *
 * @uses \App\Model\Table\NudgesTable
 */
class NudgesTableTest extends TestCase
{
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Categories',
        'app.FundingCycles',
        'app.Nudges',
        'app.Projects',
        'app.Users',
    ];

    private NudgesTable $Nudges;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\NudgesTable $table */
        $table = $this->getTableLocator()->get('Nudges');
        $this->Nudges = $table;
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [['project_id' => 1, 'type' => Nudge::TYPE_REPORT_DUE, 'user_id' => 1], []],
            'missing type' => [['project_id' => 1, 'user_id' => 1], ['type']],
            'non-integers' => [
                ['project_id' => 'a', 'type' => 'b', 'user_id' => 'c'],
                ['project_id', 'type', 'user_id'],
            ],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $data, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Nudges, $data);
    }

    /**
     * @return void
     */
    public function testBuildRules(): void
    {
        $nudge = $this->Nudges->newEntity(['project_id' => 999, 'type' => 1, 'user_id' => 999]);
        $nudge->patch(['project_id' => 999, 'user_id' => 999], ['guard' => false]);

        $this->assertFalse($this->Nudges->save($nudge));
        $this->assertSame(['user_id', 'project_id'], array_keys($nudge->getErrors()));
    }

    /**
     * The failure path isn't covered. It passes values rather than variable names to compact(), so its alert message
     * doesn't include any details.
     *
     * @return void
     */
    public function testAddNudge(): void
    {
        $this->Nudges->addNudge(2, 1, Nudge::TYPE_VOTE_START);

        $this->assertTrue($this->Nudges->exists([
            'project_id' => 1,
            'type' => Nudge::TYPE_VOTE_START,
            'user_id' => 2,
        ]));
    }
}
