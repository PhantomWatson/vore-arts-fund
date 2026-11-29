<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\ArticlesTable;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\ArticlesTable Test Case
 *
 * @uses \App\Model\Table\ArticlesTable
 */
class ArticlesTableTest extends TestCase
{
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.ArticleImages',
        'app.Articles',
        'app.Users',
    ];

    private ArticlesTable $Articles;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\ArticlesTable $table */
        $table = $this->getTableLocator()->get('Articles');
        $this->Articles = $table;
    }

    private const array VALID_DATA = [
        'body' => 'Body',
        'dated' => '2025-01-01',
        'is_published' => true,
        'slug' => 'a-new-article',
        'title' => 'A new article',
        'user_id' => 1,
    ];

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [[], []],
            'no date' => [['dated' => ''], []],
            'invalid date' => [['dated' => 'someday'], ['dated']],
            'blank required fields' => [['body' => '', 'slug' => '', 'title' => ''], ['body', 'slug', 'title']],
            'title and slug too long' => [
                ['slug' => str_repeat('a', 101), 'title' => str_repeat('a', 101)],
                ['slug', 'title'],
            ],
            'non-boolean publication flag' => [['is_published' => 'maybe'], ['is_published']],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $overrides, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Articles, $overrides + self::VALID_DATA);
    }

    /**
     * Tests that articles must have an existing author and a unique slug
     *
     * @return void
     */
    public function testBuildRules(): void
    {
        $article = $this->Articles->newEmptyEntity();
        $article->patch(
            ['slug' => 'lorem-ipsum-dolor-sit-amet', 'user_id' => 999] + self::VALID_DATA,
            ['guard' => false],
        );

        $this->assertFalse($this->Articles->save($article));
        $this->assertEqualsCanonicalizing(['slug', 'user_id'], array_keys($article->getErrors()));
    }
}
