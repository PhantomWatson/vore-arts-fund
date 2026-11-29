<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\Vote;
use Cake\Http\Exception\InternalErrorException;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Entity\Vote Test Case
 *
 * @uses \App\Model\Entity\Vote
 */
class VoteTest extends TestCase
{
    /**
     * @return array<string, array{int, int, float}>
     */
    public static function weightProvider(): array
    {
        // Rank, number of selected projects, weight
        return [
            'only choice' => [1, 1, 1.0],
            'first of four' => [1, 4, 1.0],
            'second of four' => [2, 4, 0.75],
            'third of four' => [3, 4, 0.5],
            'last of four' => [4, 4, 0.25],
        ];
    }

    /**
     * Tests that vote weights decrease evenly with rank
     *
     * @return void
     */
    #[DataProvider('weightProvider')]
    public function testCalculateWeight(int $rank, int $count, float $expected): void
    {
        // Loose comparison, since a rank of 1 produces an integer
        $this->assertEquals($expected, Vote::calculateWeight($rank, $count));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidRankProvider(): array
    {
        return [
            'below range' => [0],
            'above range' => [5],
        ];
    }

    /**
     * Tests that ranks outside of the valid range are rejected
     *
     * @return void
     */
    #[DataProvider('invalidRankProvider')]
    public function testCalculateWeightWithInvalidRank(int $rank): void
    {
        $this->expectException(InternalErrorException::class);
        Vote::calculateWeight($rank, 4);
    }
}
