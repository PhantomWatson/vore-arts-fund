<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\Project;
use App\Model\Table\UsersTable;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\UsersTable Test Case
 *
 * @uses \App\Model\Table\UsersTable
 */
class UsersTableTest extends TestCase
{
    use InsertRowTrait;
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Bios',
        'app.Categories',
        'app.FundingCycles',
        'app.Projects',
        'app.Users',
    ];

    private UsersTable $Users;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\UsersTable $table */
        $table = $this->getTableLocator()->get('Users');
        $this->Users = $table;
    }

    private const array VALID_DATA = [
        'email' => 'new@example.com',
        'is_admin' => false,
        'is_verified' => false,
        'name' => 'New User',
        'password' => 'password',
        'registerEmail' => 'new@example.com',
        'registerPassword' => 'password',
    ];

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [[], []],
            'invalid emails' => [['email' => 'nope', 'registerEmail' => 'nope'], ['email', 'registerEmail']],
            'blank required fields' => [
                ['name' => '', 'password' => '', 'registerPassword' => ''],
                ['name', 'password', 'registerPassword'],
            ],
            'too long' => [
                [
                    'address' => str_repeat('a', 51),
                    'name' => str_repeat('a', 201),
                    'password' => str_repeat('a', 201),
                    'registerPassword' => str_repeat('a', 201),
                    'zipcode' => str_repeat('1', 11),
                ],
                ['address', 'name', 'password', 'registerPassword', 'zipcode'],
            ],
            'non-boolean flags' => [['is_admin' => 'maybe', 'is_verified' => 'maybe'], ['is_admin', 'is_verified']],
            // No minimum password length is enforced here. Is that intentional?
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $overrides, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Users, $overrides + self::VALID_DATA);
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function uniquePhoneProvider(): array
    {
        // Phone number, configured test phone number, whether it should be accepted
        return [
            'unused number' => ['7655559999', '', true],
            'number in use' => ['7655550001', '', false],
            'number in use, formatted differently' => ['(765) 555-0001', '', false],
            'test number can be reused' => ['7655550001', '7655550001', true],
            'no number' => ['', '', true],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('uniquePhoneProvider')]
    public function testBuildRulesUniquePhone(string $phone, string $testPhoneNumber, bool $expected): void
    {
        Configure::write('testPhoneNumber', $testPhoneNumber);
        $user = $this->Users->newEmptyEntity();
        $user->patch(
            ['email' => 'new@example.com', 'is_admin' => false, 'name' => 'New User', 'phone' => $phone],
            ['guard' => false],
        );

        $this->assertSame($expected, (bool)$this->Users->checkRules($user));
        $this->assertSame($expected ? [] : ['phone'], array_keys($user->getErrors()));
    }

    /**
     * Tests that users can be updated without their own phone numbers counting as duplicates
     *
     * @return void
     */
    public function testBuildRulesAllowsOwnPhone(): void
    {
        Configure::write('testPhoneNumber', '');
        $user = $this->Users->get(1);
        $user->name = 'Renamed';

        $this->assertNotFalse($this->Users->save($user));
    }

    /**
     * @return void
     */
    public function testBuildRulesUniqueEmail(): void
    {
        $user = $this->Users->newEmptyEntity();
        $user->patch(
            ['email' => 'test@test.com', 'is_admin' => false, 'name' => 'New User', 'phone' => ''],
            ['guard' => false],
        );

        $this->assertFalse($this->Users->checkRules($user));
        $this->assertSame(['email'], array_keys($user->getErrors()));
    }

    /**
     * Tests that only users with disbursed loans are returned, by name, with the most recent loans first
     *
     * @return void
     */
    public function testFindForDiscountEligibility(): void
    {
        $older = $this->insertProject([
            'loan_agreement_date' => '2023-01-01 00:00:00',
            'status_id' => Project::STATUS_AWARDED_AND_DISBURSED,
            'user_id' => 2,
        ]);
        $newer = $this->insertProject([
            'loan_agreement_date' => '2024-01-01 00:00:00',
            'status_id' => Project::STATUS_AWARDED_AND_DISBURSED,
            'user_id' => 2,
        ]);
        $this->insertProject(['status_id' => Project::STATUS_AWARDED_AND_DISBURSED, 'user_id' => 3]);
        $this->insertProject(['status_id' => Project::STATUS_AWARDED_NOT_YET_DISBURSED, 'user_id' => 1]);

        $users = $this->Users->find('forDiscountEligibility')->all()->toList();

        $this->assertSame(['Admin User', 'Verified User'], array_column($users, 'name'));
        $this->assertSame([$newer, $older], array_column($users[1]->projects, 'id'));
    }

    /**
     * Tests that board members are returned with their bios, in the configured order
     *
     * @return void
     */
    public function testGetBoardMembers(): void
    {
        Configure::write('boardMemberUserIds', [3, 1]);

        $members = $this->Users->getBoardMembers()->toList();

        $this->assertSame([3, 1], array_column($members, 'id'));
        $this->assertSame('Director', $members[1]->bio->title);
    }

    /**
     * @return void
     */
    public function testGetBoardMembersWhenNotConfigured(): void
    {
        Configure::write('boardMemberUserIds', []);

        $this->assertSame([], $this->Users->getBoardMembers());
    }
}
