<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\BiosTable;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\BiosTable Test Case
 *
 * @uses \App\Model\Table\BiosTable
 */
class BiosTableTest extends TestCase
{
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Bios',
        'app.Users',
    ];

    private BiosTable $Bios;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\BiosTable $table */
        $table = $this->getTableLocator()->get('Bios');
        $this->Bios = $table;
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [['bio' => 'Bio', 'title' => 'Title', 'user_id' => 1], []],
            'too long' => [['bio' => str_repeat('a', 2001), 'title' => str_repeat('a', 101)], ['bio', 'title']],
            'non-integer user ID' => [['user_id' => 'a'], ['user_id']],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $data, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Bios, $data);
    }

    /**
     * @return void
     */
    public function testBuildRules(): void
    {
        $bio = $this->Bios->newEntity(['bio' => 'Bio', 'title' => 'Title', 'user_id' => 999]);

        $this->assertFalse($this->Bios->save($bio));
        $this->assertSame(['user_id'], array_keys($bio->getErrors()));
    }

    /**
     * @return void
     */
    public function testGetForUserWithExistingBio(): void
    {
        $this->assertSame(1, $this->Bios->getForUser(1)->id);
    }

    /**
     * Tests that users without bios get an unsaved placeholder
     *
     * @return void
     */
    public function testGetForUserWithoutBio(): void
    {
        $bio = $this->Bios->getForUser(2);

        $this->assertTrue($bio->isNew());
        $this->assertSame(2, $bio->user_id);
        $this->assertSame('Director', $bio->title);
        $this->assertSame('Verified User is...', $bio->bio);
        $this->assertFalse($this->Bios->exists(['user_id' => 2]));
    }
}
