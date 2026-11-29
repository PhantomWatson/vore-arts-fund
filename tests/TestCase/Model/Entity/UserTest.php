<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\User;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;

/**
 * App\Model\Entity\User Test Case
 *
 * @uses \App\Model\Entity\User
 */
class UserTest extends TestCase
{
    /**
     * Returns a verified user whose properties haven't been changed
     *
     * @return \App\Model\Entity\User
     */
    private function getVerifiedUser(): User
    {
        $user = new User();
        $user->set('phone', '7655550001');
        $user->set('is_verified', true);
        $user->clean();

        return $user;
    }

    /**
     * Tests that passwords are hashed when set
     *
     * @return void
     */
    public function testPasswordIsHashed(): void
    {
        $user = new User(['password' => 'Password']);

        $this->assertNotSame('Password', $user->password);
        $this->assertTrue((new DefaultPasswordHasher())->check('Password', $user->password));
    }

    /**
     * Tests that an empty password isn't hashed, so that validation can still recognize it as empty
     *
     * @return void
     */
    public function testEmptyPasswordIsNotHashed(): void
    {
        $this->assertSame('', (new User(['password' => '']))->password);
    }

    /**
     * Tests that password hashes are never included in serialized output
     *
     * @return void
     */
    public function testPasswordIsHidden(): void
    {
        $user = new User(['name' => 'Jimmy', 'password' => 'Password']);

        $this->assertArrayNotHasKey('password', $user->toArray());
    }

    /**
     * Tests that everything but digits is removed from phone numbers
     *
     * @return void
     */
    public function testCleanPhone(): void
    {
        $this->assertSame('17655551234', User::cleanPhone('+1 (765) 555-1234'));
        $this->assertSame('', User::cleanPhone(null));

        // Not covered: extensions (their digits are currently appended to the number)
    }

    /**
     * Tests that changing a phone number cleans it and requires the user to verify it again
     *
     * @return void
     */
    public function testChangingPhoneRemovesVerification(): void
    {
        $user = $this->getVerifiedUser();
        $user->set('phone', '(765) 555-9999');

        $this->assertSame('7655559999', $user->phone);
        $this->assertFalse($user->is_verified);
    }

    /**
     * Tests that re-submitting the same phone number in a different format doesn't remove verification
     *
     * @return void
     */
    public function testReformattingPhoneKeepsVerification(): void
    {
        $user = $this->getVerifiedUser();
        $user->set('phone', '(765) 555-0001');

        $this->assertTrue($user->is_verified);
    }

    /**
     * Tests that only the configured user is a super admin
     *
     * @return void
     */
    public function testIsSuperAdmin(): void
    {
        Configure::write('superAdminUserId', 3);

        $this->assertTrue((new User(['id' => 3]))->is_super_admin);
        $this->assertFalse((new User(['id' => 2]))->is_super_admin);
    }

    /**
     * Tests that no saved user is a super admin if none is configured
     *
     * @return void
     */
    public function testIsSuperAdminWhenNotConfigured(): void
    {
        Configure::write('superAdminUserId', null);

        $this->assertFalse((new User(['id' => 1]))->is_super_admin);
    }
}
