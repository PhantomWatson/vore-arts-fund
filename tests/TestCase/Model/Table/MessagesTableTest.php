<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\MessagesTable;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\MessagesTable Test Case
 *
 * @uses \App\Model\Table\MessagesTable
 */
class MessagesTableTest extends TestCase
{
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Categories',
        'app.FundingCycles',
        'app.Messages',
        'app.Projects',
        'app.Users',
    ];

    private MessagesTable $Messages;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\MessagesTable $table */
        $table = $this->getTableLocator()->get('Messages');
        $this->Messages = $table;
    }

    private const array VALID_DATA = [
        'body' => 'A message',
        'is_unread' => true,
    ];

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [[], []],
            'blank body' => [['body' => ''], ['body']],
            'body too long' => [['body' => str_repeat('a', 2001)], ['body']],
            'non-boolean unread flag' => [['is_unread' => 'maybe'], ['is_unread']],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $overrides, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Messages, $overrides + self::VALID_DATA);
    }

    /**
     * @return void
     */
    public function testBuildRules(): void
    {
        $message = $this->Messages->newEmptyEntity();
        $message->patch(['project_id' => 999, 'user_id' => 999] + self::VALID_DATA, ['guard' => false]);

        $this->assertFalse($this->Messages->save($message));
        $this->assertSame(['user_id', 'project_id'], array_keys($message->getErrors()));
    }
}
