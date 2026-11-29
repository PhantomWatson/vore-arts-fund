<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\Answer;
use Cake\TestSuite\TestCase;

/**
 * App\Model\Entity\Answer Test Case
 *
 * @uses \App\Model\Entity\Answer
 */
class AnswerTest extends TestCase
{
    /**
     * Tests that answers are split into paragraphs and URLs are turned into links
     *
     * @return void
     */
    public function testFormattedAnswerAddsParagraphsAndLinks(): void
    {
        $answer = new Answer(['answer' => "First paragraph\n\nSee https://voreartsfund.org"]);
        $result = $answer->formatted_answer;

        $this->assertSame(2, substr_count($result, '<p>'));
        $this->assertStringContainsString('<a href="https://voreartsfund.org"', $result);
    }

    /**
     * Tests that user-supplied HTML is removed, since the formatted answer is output without escaping
     *
     * @return void
     */
    public function testFormattedAnswerStripsTags(): void
    {
        $answer = new Answer(['answer' => '<script>alert(1)</script><b>Bold</b>']);
        $result = $answer->formatted_answer;

        $this->assertStringNotContainsString('<script', $result);
        $this->assertStringNotContainsString('<b>', $result);
        $this->assertStringContainsString('Bold', $result);
    }
}
