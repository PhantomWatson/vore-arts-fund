<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * BiosFixture
 */
class BiosFixture extends TestFixture
{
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
                'title' => 'Director',
                'bio' => 'Lorem ipsum dolor sit amet',
                'image' => 'headshot.jpg',
                'created' => '2025-02-15 05:57:48',
                'modified' => '2025-02-15 05:57:48',
            ],
        ];
        parent::init();
    }
}
