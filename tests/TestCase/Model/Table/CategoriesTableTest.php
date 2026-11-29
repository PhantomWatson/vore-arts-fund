<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\CategoriesTable;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\CategoriesTable Test Case
 *
 * @uses \App\Model\Table\CategoriesTable
 */
class CategoriesTableTest extends TestCase
{
    use InsertRowTrait;
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Categories',
    ];

    private CategoriesTable $Categories;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\CategoriesTable $table */
        $table = $this->getTableLocator()->get('Categories');
        $this->Categories = $table;
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [['name' => 'Music'], []],
            'missing name' => [[], ['name']],
            'blank name' => [['name' => ''], ['name']],
            'name too long' => [['name' => str_repeat('a', 201)], ['name']],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $data, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Categories, $data);
    }

    /**
     * Tests that categories are alphabetized, except that "Other" categories come last
     *
     * @return void
     */
    public function testGetOrdered(): void
    {
        $this->Categories->deleteAll([]);
        foreach (['Visual art', 'Other', 'Music', 'Another kind of other', 'Dance'] as $name) {
            $this->insertRow('Categories', ['name' => $name]);
        }

        $this->assertSame(
            ['Dance', 'Music', 'Visual art', 'Another kind of other', 'Other'],
            array_values($this->Categories->getOrdered()),
        );
    }
}
