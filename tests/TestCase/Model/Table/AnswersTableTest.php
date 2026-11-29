<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\AnswersTable;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\AnswersTable Test Case
 *
 * @uses \App\Model\Table\AnswersTable
 */
class AnswersTableTest extends TestCase
{
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Answers',
        'app.Categories',
        'app.FundingCycles',
        'app.Projects',
        'app.Questions',
        'app.Users',
    ];

    private AnswersTable $Answers;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\AnswersTable $table */
        $table = $this->getTableLocator()->get('Answers');
        $this->Answers = $table;
    }

    private const array VALID_DATA = [
        'answer' => 'An answer',
        'project_id' => 1,
        'question_id' => 1,
    ];

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [[], []],
            'blank answer' => [['answer' => ''], ['answer']],
            'answer at the length limit' => [['answer' => str_repeat('a', 2000)], []],
            'answer over the length limit' => [['answer' => str_repeat('a', 2001)], ['answer']],
            'non-integer IDs' => [['project_id' => 'a', 'question_id' => 'b'], ['project_id', 'question_id']],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $overrides, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Answers, $overrides + self::VALID_DATA);
    }

    /**
     * Tests that browser line breaks don't count double toward the length limit
     *
     * @return void
     */
    public function testBeforeMarshalNormalizesLineBreaks(): void
    {
        $answer = $this->Answers->newEntity(['answer' => str_repeat("a\r\n", 1000)] + self::VALID_DATA);

        $this->assertSame([], $answer->getErrors());
        $this->assertSame(str_repeat("a\n", 1000), $answer->answer);
    }

    /**
     * @return void
     */
    public function testBuildRules(): void
    {
        $answer = $this->Answers->newEntity(['project_id' => 999, 'question_id' => 999] + self::VALID_DATA);

        $this->assertFalse($this->Answers->save($answer));
        $this->assertSame(['project_id', 'question_id'], array_keys($answer->getErrors()));
    }
}
