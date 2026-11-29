<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\QuestionsTable;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\QuestionsTable Test Case
 *
 * Not covered: the delete rule in buildRules(). It\x27s meant to prevent deleting questions that have answers, but it
 * appears to do the opposite: it only permits deletion of questions that have answers.
 *
 * @uses \App\Model\Table\QuestionsTable
 */
class QuestionsTableTest extends TestCase
{
    use InsertRowTrait;
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Answers',
        'app.Categories',
        'app.FundingCycles',
        'app.Projects',
        'app.Questions',
        'app.Users',
    ];

    private QuestionsTable $Questions;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\QuestionsTable $table */
        $table = $this->getTableLocator()->get('Questions');
        $this->Questions = $table;
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [['enabled' => true, 'question' => 'Why?', 'weight' => 1], []],
            'missing question' => [['enabled' => true, 'weight' => 1], ['question']],
            'empty question' => [['question' => ''], ['question']],
            'whitespace-only question' => [['question' => " \n\t "], ['question']],
            'wrong types' => [
                ['enabled' => 'maybe', 'question' => 'Why?', 'weight' => 'heavy'],
                ['enabled', 'weight'],
            ],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $data, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Questions, $data);
    }

    /**
     * Tests that only enabled questions are returned, in order of weight
     *
     * @return void
     */
    public function testFindForProject(): void
    {
        $third = $this->insertRow('Questions', ['enabled' => true, 'question' => 'Third', 'weight' => 3]);
        $this->insertRow('Questions', ['enabled' => false, 'question' => 'Disabled', 'weight' => 4]);
        $second = $this->insertRow('Questions', ['enabled' => true, 'question' => 'Second', 'weight' => 2]);

        $ids = $this->Questions->find('forProject')->all()->extract('id')->toList();

        $this->assertSame([1, $second, $third], $ids);
    }

    /**
     * @return void
     */
    public function testGetHighestWeight(): void
    {
        $this->insertRow('Questions', ['enabled' => true, 'question' => 'Enabled', 'weight' => 5]);
        $this->insertRow('Questions', ['enabled' => false, 'question' => 'Disabled', 'weight' => 10]);

        $this->assertSame(5, $this->Questions->getHighestWeight());
    }

    /**
     * @return void
     */
    public function testGetHighestWeightWithoutQuestions(): void
    {
        $this->Questions->updateAll(['enabled' => false], []);

        $this->assertSame(0, $this->Questions->getHighestWeight());
    }
}
