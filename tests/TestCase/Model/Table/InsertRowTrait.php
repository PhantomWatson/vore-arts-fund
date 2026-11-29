<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\Project;
use Cake\I18n\DateTime;

/**
 * Creates records for tests without triggering validation, rules, or model callbacks, so that arranging a test can't
 * cause the behavior being tested
 */
trait InsertRowTrait
{
    /**
     * @param string $tableAlias e.g. 'Projects'
     * @param array<string, mixed> $data Column values
     * @return int ID of the new record
     */
    protected function insertRow(string $tableAlias, array $data): int
    {
        $table = $this->getTableLocator()->get($tableAlias);
        foreach (['created', 'modified'] as $column) {
            if ($table->getSchema()->hasColumn($column)) {
                $data += [$column => new DateTime()];
            }
        }

        $statement = $table->insertQuery()
            ->insert(array_keys($data))
            ->values($data)
            ->execute();

        return (int)$statement->lastInsertId();
    }

    /**
     * Creates a project belonging to the fixture user, category, and funding cycle unless specified otherwise
     *
     * @param array<string, mixed> $data Column values
     * @return int ID of the new project
     */
    protected function insertProject(array $data = []): int
    {
        return $this->insertRow('Projects', $data + [
            'accept_partial_payout' => false,
            'amount_requested' => 100,
            'category_id' => 1,
            'description' => 'Description',
            'funding_cycle_id' => 1,
            'status_id' => Project::STATUS_UNDER_REVIEW,
            'title' => 'Project',
            'user_id' => 1,
        ]);
    }

    /**
     * Creates a funding cycle with periods defined relative to the current time
     *
     * @param array{string, string, string, string} $offsets Application begin and end, then vote begin and end
     * @return int ID of the new funding cycle
     */
    protected function insertCycle(array $offsets): int
    {
        [$applicationBegin, $applicationEnd, $voteBegin, $voteEnd] = $offsets;

        return $this->insertRow('FundingCycles', [
            'application_begin' => new DateTime($applicationBegin),
            'application_end' => new DateTime($applicationEnd),
            'funding_available' => 1000,
            'is_finalized' => false,
            'resubmit_deadline' => new DateTime($applicationEnd),
            'vote_begin' => new DateTime($voteBegin),
            'vote_end' => new DateTime($voteEnd),
        ]);
    }
}
