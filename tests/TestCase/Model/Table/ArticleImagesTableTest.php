<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\ArticleImagesTable;
use Cake\TestSuite\TestCase;

/**
 * App\Model\Table\ArticleImagesTable Test Case
 *
 * Behavior inherited from ImagesTable is covered by ProjectImagesTableTest.
 *
 * @uses \App\Model\Table\ArticleImagesTable
 */
class ArticleImagesTableTest extends TestCase
{
    protected array $fixtures = [
        'app.ArticleImages',
        'app.Articles',
        'app.Users',
    ];

    private ArticleImagesTable $ArticleImages;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\ArticleImagesTable $table */
        $table = $this->getTableLocator()->get('ArticleImages');
        $this->ArticleImages = $table;
    }

    /**
     * @return void
     */
    public function testBuildRules(): void
    {
        $image = $this->ArticleImages->newEmptyEntity();
        $image->patch(['article_id' => 999, 'filename' => 'image.jpg', 'weight' => 1], ['guard' => false]);

        $this->assertFalse($this->ArticleImages->save($image));
        $this->assertSame(['article_id'], array_keys($image->getErrors()));
    }

    /**
     * @return void
     */
    public function testIsOwnedBy(): void
    {
        $this->assertTrue($this->ArticleImages->isOwnedBy(1, 1));
        $this->assertFalse($this->ArticleImages->isOwnedBy(1, 2));
    }
}
