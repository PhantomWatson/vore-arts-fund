<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\ReportsTable;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\ReportsTable Test Case
 *
 * @uses \App\Model\Table\ReportsTable
 */
class ReportsTableTest extends TestCase
{
    use InsertRowTrait;
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Categories',
        'app.FundingCycles',
        'app.Projects',
        'app.Reports',
        'app.Users',
    ];

    private ReportsTable $Reports;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\ReportsTable $table */
        $table = $this->getTableLocator()->get('Reports');
        $this->Reports = $table;
    }

    private const array VALID_DATA = [
        'body' => 'A report',
        'is_final' => false,
        'project_id' => 1,
        'user_id' => 1,
    ];

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [[], []],
            'blank body' => [['body' => ''], ['body']],
            'wrong types' => [
                ['is_final' => 'maybe', 'project_id' => 'a', 'user_id' => 'b'],
                ['is_final', 'project_id', 'user_id'],
            ],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $overrides, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Reports, $overrides + self::VALID_DATA);
    }

    /**
     * @return void
     */
    public function testBuildRules(): void
    {
        $report = $this->Reports->newEmptyEntity();
        $report->patch(['project_id' => 999, 'user_id' => 999] + self::VALID_DATA, ['guard' => false]);

        $this->assertFalse($this->Reports->save($report));
        $this->assertSame(['user_id', 'project_id'], array_keys($report->getErrors()));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function afterSaveProvider(): array
    {
        return [
            'final report' => [true],
            'interim report' => [false],
        ];
    }

    /**
     * Tests that submitting a final report finalizes the project
     *
     * @return void
     */
    #[DataProvider('afterSaveProvider')]
    public function testAfterSave(bool $isFinal): void
    {
        $report = $this->Reports->newEmptyEntity();
        $report->patch(['is_final' => $isFinal] + self::VALID_DATA, ['guard' => false]);
        $this->Reports->saveOrFail($report);

        $this->assertSame($isFinal, $this->getTableLocator()->get('Projects')->get(1)->is_finalized);
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    public static function deadlineProvider(): array
    {
        // Date of the last report, expected deadline. The loan was awarded on 2024-03-01.
        return [
            'no reports' => [null, '2025-03-01'],
            'one year after the last report' => ['2025-06-15 12:00:00', '2026-06-15'],
            'never earlier than one year after the award' => ['2023-01-01 12:00:00', '2025-03-01'],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('deadlineProvider')]
    public function testGetDeadlineForNextReport(?string $lastReport, string $expected): void
    {
        $this->Reports->deleteAll([]);
        if ($lastReport) {
            // An older report, which should be ignored
            foreach (['2022-01-01 12:00:00', $lastReport] as $created) {
                $this->insertRow('Reports', ['created' => new DateTime($created)] + self::VALID_DATA);
            }
        }
        $project = $this->getTableLocator()->get('Projects')->get(1);
        $project->loan_awarded_date = new Date('2024-03-01');

        $this->assertSame($expected, $this->Reports->getDeadlineForNextReport($project)->format('Y-m-d'));
    }
}
