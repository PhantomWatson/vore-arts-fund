<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\Bio;
use Cake\TestSuite\TestCase;

/**
 * App\Model\Entity\Bio Test Case
 *
 * @uses \App\Model\Entity\Bio
 */
class BioTest extends TestCase
{
    /**
     * Tests that bios are split into paragraphs and URLs are turned into links
     *
     * @return void
     */
    public function testFormattedBio(): void
    {
        $bio = new Bio(['bio' => "First paragraph\n\nSee https://voreartsfund.org"]);
        $result = $bio->formatted_bio;

        $this->assertSame(2, substr_count($result, '<p>'));
        $this->assertStringContainsString('<a href="https://voreartsfund.org"', $result);

        // Not covered: HTML in bios. Unlike Answer, Bio doesn't strip tags, and the result is output unescaped.
    }

    /**
     * Tests the headshot URL
     *
     * @return void
     */
    public function testImageUrl(): void
    {
        $bio = new Bio(['image' => 'headshot.jpg', 'user_id' => 5]);
        $this->assertSame('/img/bios/5/headshot.jpg', $bio->image_url);
    }

    /**
     * Tests that there's no headshot URL without a headshot
     *
     * @return void
     */
    public function testImageUrlWithoutImage(): void
    {
        $bio = new Bio(['image' => null, 'user_id' => 5]);
        $this->assertFalse($bio->image_url);
    }
}
