<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\Article;
use Cake\I18n\Date;
use Cake\TestSuite\TestCase;

/**
 * App\Model\Entity\Article Test Case
 *
 * @uses \App\Model\Entity\Article
 */
class ArticleTest extends TestCase
{
    /**
     * The slug of the article in ArticlesFixture, and a title that produces it
     */
    private const string TAKEN_SLUG = 'lorem-ipsum-dolor-sit-amet';
    private const string TAKEN_TITLE = 'Lorem ipsum dolor sit amet';

    /**
     * Fixtures
     *
     * @var list<string>
     */
    protected array $fixtures = [
        'app.Articles',
        'app.Users',
    ];

    /**
     * Adds an article with the specified slug, bypassing the table's callbacks and rules
     *
     * @param string $slug Slug
     * @return void
     */
    private function insertArticleWithSlug(string $slug): void
    {
        $this->fetchTable('Articles')->getConnection()->insert(
            'articles',
            [
                'body' => 'Body',
                'created' => '2025-05-01 00:00:00',
                'dated' => '2025-05-01',
                'is_published' => 1,
                'modified' => '2025-05-01 00:00:00',
                'slug' => $slug,
                'title' => 'Title',
                'user_id' => 1,
            ],
        );
    }

    /**
     * @param string $title Article title
     * @return \App\Model\Entity\Article
     */
    private function getArticle(string $title): Article
    {
        return new Article(['dated' => new Date('2025-05-01'), 'title' => $title]);
    }

    /**
     * Tests that an unused slug is based only on the title
     *
     * @return void
     */
    public function testGenerateUniqueSlug(): void
    {
        $this->assertSame('a-new-article', $this->getArticle('A New Article!')->generateUniqueSlug());
    }

    /**
     * Tests that the date is appended to a slug that's already in use
     *
     * @return void
     */
    public function testGenerateUniqueSlugAppendsDate(): void
    {
        $this->assertSame(
            self::TAKEN_SLUG . '-2025-05-01',
            $this->getArticle(self::TAKEN_TITLE)->generateUniqueSlug(),
        );
    }

    /**
     * Tests that an incrementing number is appended when the dated slug is also in use
     *
     * @return void
     */
    public function testGenerateUniqueSlugAppendsNumber(): void
    {
        $this->insertArticleWithSlug(self::TAKEN_SLUG . '-2025-05-01');
        $this->insertArticleWithSlug(self::TAKEN_SLUG . '-2025-05-01-2');

        $this->assertSame(
            self::TAKEN_SLUG . '-2025-05-01-3',
            $this->getArticle(self::TAKEN_TITLE)->generateUniqueSlug(),
        );
    }

    /**
     * Tests that slugs are truncated to the maximum length, including any suffix
     *
     * @return void
     */
    public function testGenerateUniqueSlugTruncates(): void
    {
        $article = $this->getArticle(str_repeat('a', 150));
        $slug = $article->generateUniqueSlug();
        $this->assertSame(str_repeat('a', Article::MAX_SLUG_LENGTH), $slug);

        $this->insertArticleWithSlug($slug);
        $datedSlug = $article->generateUniqueSlug();
        $this->assertSame(Article::MAX_SLUG_LENGTH, strlen($datedSlug));
        $this->assertStringEndsWith('-2025-05-01', $datedSlug);

        // Not covered: numbered suffixes of two or more digits at the maximum length
    }

    /**
     * Tests that URLs are linked and that the body's HTML is preserved
     *
     * @return void
     */
    public function testFormattedBody(): void
    {
        $article = new Article(['body' => '<p><strong>Visit</strong> https://voreartsfund.org</p>']);
        $result = $article->formatted_body;

        $this->assertStringContainsString('<strong>Visit</strong>', $result);
        $this->assertStringContainsString('<a href="https://voreartsfund.org"', $result);
    }
}
