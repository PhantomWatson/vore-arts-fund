<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class RemoveUsersVerificationCode extends BaseMigration
{
    /**
     * Change Method.
     *
     * More information on this method is available here:
     * https://book.cakephp.org/migrations/5/guides/writing-migrations/migration-methods.html#the-change-method
     *
     * @return void
     */
    public function up(): void
    {
        $this->table('users')
            ->removeColumn('verification_code')
            ->update();
    }

    public function down(): void
    {
        $this->table('users')
            ->addColumn('verification_code', 'integer', [
                'default' => null,
                'limit' => 6,
                'null' => true,
            ])
            ->update();
    }
}
