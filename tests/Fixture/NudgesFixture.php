<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * NudgesFixture
 */
class NudgesFixture extends TestFixture
{
    /**
     * Throw an exception if a record has a field that isn't in the table schema, instead of silently dropping it
     *
     * @var bool
     */
    protected bool $strictFields = true;

    /**
     * Init method
     *
     * @return void
     */
    public function init(): void
    {
        $this->records = [
            [
                'id' => 1,
                'user_id' => 1,
                'project_id' => 1,
                'type' => 1,
                'created' => '2025-05-15 06:53:17',
            ],
        ];
        parent::init();
    }
}
