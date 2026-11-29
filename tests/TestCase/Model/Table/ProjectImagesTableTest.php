<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\Image;
use App\Model\Entity\ProjectImage;
use App\Model\Table\ProjectImagesTable;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\ProjectImagesTable Test Case
 *
 * Also covers the behavior inherited from ImagesTable.
 *
 * Not covered: removal of article and report images\x27 files. deleteImageFiles() only looks in the project images
 * directory, so those files appear to be left behind when their records are deleted.
 *
 * @uses \App\Model\Table\ProjectImagesTable
 */
class ProjectImagesTableTest extends TestCase
{
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Categories',
        'app.FundingCycles',
        'app.ProjectImages',
        'app.Projects',
        'app.Users',
    ];

    private ProjectImagesTable $ProjectImages;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\ProjectImagesTable $table */
        $table = $this->getTableLocator()->get('ProjectImages');
        $this->ProjectImages = $table;
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        $valid = ['caption' => 'Caption', 'filename' => 'image.jpg', 'weight' => 1];

        return [
            'valid' => [$valid, []],
            'missing required fields' => [[], ['filename', 'weight']],
            'blank caption' => [['caption' => ''] + $valid, ['caption']],
            'too long' => [
                ['caption' => str_repeat('a', 201), 'filename' => str_repeat('a', 51)] + $valid,
                ['caption', 'filename'],
            ],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $data, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->ProjectImages, $data);
    }

    /**
     * @return void
     */
    public function testBuildRules(): void
    {
        $image = $this->ProjectImages->newEmptyEntity();
        $image->patch(['filename' => 'image.jpg', 'project_id' => 999, 'weight' => 1], ['guard' => false]);

        $this->assertFalse($this->ProjectImages->save($image));
        $this->assertSame(['project_id'], array_keys($image->getErrors()));
    }

    /**
     * @return void
     */
    public function testGetByFilename(): void
    {
        $this->assertInstanceOf(ProjectImage::class, $this->ProjectImages->getByFilename('project.jpg'));
        $this->assertNull($this->ProjectImages->getByFilename('missing.jpg'));
    }

    /**
     * @return void
     */
    public function testIsOwnedBy(): void
    {
        $this->assertTrue($this->ProjectImages->isOwnedBy(1, 1));
        $this->assertFalse($this->ProjectImages->isOwnedBy(1, 2));
    }

    /**
     * Tests that deleting a record also deletes the image and its thumbnail
     *
     * @return void
     */
    public function testAfterDeleteRemovesFiles(): void
    {
        // A unique name ensures that no real image can be affected
        $filename = uniqid('test_') . '.jpg';
        $paths = [
            Image::PROJECT_IMAGES_DIR . DS . $filename,
            Image::PROJECT_IMAGES_DIR . DS . Image::THUMB_PREFIX . $filename,
        ];
        $createdDirectory = !is_dir(Image::PROJECT_IMAGES_DIR);
        if ($createdDirectory) {
            mkdir(Image::PROJECT_IMAGES_DIR, 0777, true);
        }

        try {
            array_map('touch', $paths);
            $image = $this->ProjectImages->get(1);
            $image->filename = $filename;
            $this->ProjectImages->deleteOrFail($image);

            foreach ($paths as $path) {
                $this->assertFileDoesNotExist($path);
            }
        } finally {
            foreach (array_filter($paths, 'file_exists') as $path) {
                unlink($path);
            }
            if ($createdDirectory) {
                rmdir(Image::PROJECT_IMAGES_DIR);
            }
        }
    }
}
