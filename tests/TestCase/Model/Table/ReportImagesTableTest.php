<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\ReportImagesTable;
use Cake\TestSuite\TestCase;

/**
 * App\Model\Table\ReportImagesTable Test Case
 *
 * Behavior inherited from ImagesTable is covered by ProjectImagesTableTest.
 *
 * @uses \App\Model\Table\ReportImagesTable
 */
class ReportImagesTableTest extends TestCase
{
    protected array $fixtures = [
        'app.Categories',
        'app.FundingCycles',
        'app.Projects',
        'app.ReportImages',
        'app.Reports',
        'app.Users',
    ];

    private ReportImagesTable $ReportImages;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\ReportImagesTable $table */
        $table = $this->getTableLocator()->get('ReportImages');
        $this->ReportImages = $table;
    }

    /**
     * @return void
     */
    public function testBuildRules(): void
    {
        $image = $this->ReportImages->newEmptyEntity();
        $image->patch(['filename' => 'image.jpg', 'report_id' => 999, 'weight' => 1], ['guard' => false]);

        $this->assertFalse($this->ReportImages->save($image));
        $this->assertSame(['report_id'], array_keys($image->getErrors()));
    }

    /**
     * @return void
     */
    public function testIsOwnedBy(): void
    {
        $this->assertTrue($this->ReportImages->isOwnedBy(1, 1));
        $this->assertFalse($this->ReportImages->isOwnedBy(1, 2));
    }
}
