<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\Question;
use Cake\TestSuite\TestCase;

/**
 * App\Model\Entity\Question Test Case
 *
 * @uses \App\Model\Entity\Question
 */
class QuestionTest extends TestCase
{
    /**
     * Fixtures
     *
     * @var list<string>
     */
    protected array $fixtures = [
        'app.Answers',
        'app.Categories',
        'app.FundingCycles',
        'app.Projects',
        'app.Questions',
        'app.Users',
    ];

    /**
     * Tests that a question with answers is identified as such
     *
     * @return void
     */
    public function testHasAnswers(): void
    {
        $question = $this->fetchTable('Questions')->get(1);

        $this->assertTrue($question->has_answers);
    }

    /**
     * Tests that a question without answers is identified as such
     *
     * @return void
     */
    public function testHasAnswersWithoutAnswers(): void
    {
        $question = new Question(['id' => 999]);

        $this->assertFalse($question->has_answers);
    }
}
