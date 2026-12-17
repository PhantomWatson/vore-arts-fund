<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddUserVerificationCodeSent extends BaseMigration
{
    /**
     * Change Method.
     *
     * More information on this method is available here:
     * https://book.cakephp.org/migrations/5/guides/writing-migrations/migration-methods.html#the-change-method
     *
     * @return void
     */
    public function change(): void
    {
        $table = $this->table('users');
        $table->addColumn('verification_code_sent', 'timestamp', [
            'default' => null,
            'limit' => null,
            'null' => true,
            'after' => 'is_verified',
        ]);
        $table->update();
    }
}
