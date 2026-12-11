<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Alert\ErrorAlert;
use App\Model\Entity\Project;
use ArrayObject;
use Cake\Database\Expression\QueryExpression;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Event\Event;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Projects Model
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\CategoriesTable&\Cake\ORM\Association\BelongsTo $Categories
 * @property \App\Model\Table\FundingCyclesTable&\Cake\ORM\Association\BelongsTo $FundingCycles
 * @property \App\Model\Table\ImagesTable&\Cake\ORM\Association\HasMany $Images
 * @property \App\Model\Table\MessagesTable&\Cake\ORM\Association\HasMany $Messages
 * @property \App\Model\Table\NotesTable&\Cake\ORM\Association\HasMany $Notes
 * @property \App\Model\Table\VotesTable&\Cake\ORM\Association\HasMany $Votes
 * @property \App\Model\Table\ReportsTable&\Cake\ORM\Association\HasMany $Reports
 * @property \App\Model\Table\TransactionsTable&\Cake\ORM\Association\HasMany $Transactions
 * @method \App\Model\Entity\Project get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Project newEntity(array $data, array $options = [])
 * @method \App\Model\Entity\Project[] newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Project|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Project saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Project patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \App\Model\Entity\Project[] patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Project findOrCreate(\Cake\ORM\Query\SelectQuery|callable|array $search, ?callable $callback = null, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @method \App\Model\Entity\Project[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Project>|false saveMany(iterable $entities, array $options = [])
 * @property \App\Model\Table\AnswersTable&\Cake\ORM\Association\HasMany $Answers
 * @property \App\Model\Table\NudgesTable&\Cake\ORM\Association\HasMany $Nudges
 * @method \App\Model\Entity\Project newEmptyEntity()
 * @method \App\Model\Entity\Project[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Project> saveManyOrFail(iterable $entities, array $options = [])
 * @method \App\Model\Entity\Project[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Project>|false deleteMany(iterable $entities, array $options = [])
 * @method \App\Model\Entity\Project[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Project> deleteManyOrFail(iterable $entities, array $options = [])
 * @extends \Cake\ORM\Table<array{Timestamp: \Cake\ORM\Behavior\TimestampBehavior}>
 */
class ProjectsTable extends Table
{
    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('projects');
        $this->setDisplayField('title');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('Categories', [
            'foreignKey' => 'category_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('FundingCycles', [
            'foreignKey' => 'funding_cycle_id',
            'joinType' => 'INNER',
        ]);
        $this->hasMany('Images', [
            'className' => 'ProjectImages',
            'sort' => ['Images.weight' => 'ASC'],
        ]);
        $this->hasMany('Messages', [
            'foreignKey' => 'project_id',
        ]);
        $this->hasMany('Notes', [
            'foreignKey' => 'project_id',
        ]);
        $this->hasMany('Votes', [
            'foreignKey' => 'project_id',
        ]);
        $this->hasMany('Answers', [
            'foreignKey' => 'project_id',
            'dependent' => true,
            'saveStrategy' => 'replace',
        ]);
        $this->hasMany('Reports', [
            'foreignKey' => 'project_id',
        ]);
        $this->hasMany('Transactions', [
            'foreignKey' => 'project_id',
        ]);
        $this->hasMany('Nudges', [
            'foreignKey' => 'project_id',
        ]);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->scalar('title')
            ->maxLength('title', 200)
            ->requirePresence('title', 'create')
            ->notEmptyString('title');

        $validator
            ->scalar('description')
            ->maxLength('description', 2000)
            ->requirePresence('description', 'create')
            ->notEmptyString('description');

        $validator
            ->integer('amount_requested')
            ->requirePresence('amount_requested', 'create')
            ->notEmptyString('amount_requested')
            ->greaterThan('amount_requested', 0, 'Please request an amount greater than $0.')
            ->lessThan(
                'amount_requested',
                Project::MAXIMUM_ALLOWED_REQUEST + 1,
                'Sorry, but that request was too large. Please limit your request to no more than $'
                . number_format(Project::MAXIMUM_ALLOWED_REQUEST) . '.',
            );

        $validator
            ->boolean('accept_partial_payout')
            ->requirePresence('accept_partial_payout', 'create')
            ->notEmptyString('accept_partial_payout');

        $validator
            ->scalar('check_name')
            ->maxLength('check_name', 50)
            ->notEmptyString('check_name')
            ->requirePresence('check_name', 'create');

        $validator
            ->notEmptyString('loan_agreement_date')
            ->dateTime('loan_agreement_date');

        $validator
            ->notEmptyString('loan_due_date')
            ->dateTime('loan_due_date');

        $validator
            ->integer('loan_agreement_version')
            ->greaterThan('loan_agreement_version', 0)
            ->notEmptyString('loan_agreement_version');

        $validator
            ->scalar('tin')
            ->notEmptyString('tin');

        $validator
            ->scalar('address')
            ->maxLength('address', 50)
            ->notEmptyString('address');

        $validator
            ->scalar('zipcode')
            ->maxLength('zipcode', 10)
            ->notEmptyString('zipcode');

        $validator
            ->scalar('loan_agreement_signature')
            ->maxLength('loan_agreement_signature', 100)
            ->requirePresence('loan_agreement_signature', false)
            ->notEmptyString('loan_agreement_signature');

        $validator->boolean('is_finalized');

        $validator->boolean('is_repaid');

        $validator
            ->date('loan_agreement_date')
            ->requirePresence('loan_agreement_date', false);

        return $validator;
    }

    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn(['user_id'], 'Users'));
        $rules->add($rules->existsIn(['category_id'], 'Categories'));
        $rules->add($rules->existsIn(['funding_cycle_id'], 'FundingCycles'));
        $rules->add(
            function ($entity) {
                return in_array($entity->status_id, array_keys(Project::getStatuses()))
                    ? true
                    : 'Invalid status: ' . $entity->status_id;
            },
            'validStatus',
            ['errorField' => 'status_id'],
        );
        $rules->add(
            function ($entity) {
                if ($entity->status_id == Project::STATUS_AWARDED_NOT_YET_DISBURSED) {
                    return $entity->amount_awarded > 0
                        ? true
                        : 'Must include loan amount when declaring a project awarded';
                }
                return true;
            },
            'mustIncludeAmountAwardedWhenAwarded',
            ['errorField' => 'amount_awarded'],
        );

        return $rules;
    }

    /**
     * Returns a project entity for the apply/edit form
     *
     * @param int $projectId
     * @return EntityInterface|Project|null
     */
    public function getForForm($projectId)
    {
        return $this
            ->find('notDeleted')
            ->where(['Projects.id' => $projectId])
            ->contain([
                'Answers',
                'FundingCycles',
                'Images' => function (Query $q) {
                    return $q->orderByAsc('weight');
                },
            ])
            ->first();
    }

    /**
     * @param int $projectId
     * @return Project
     */
    public function getForViewing(int $projectId)
    {
        return $this->getNotDeleted(
            $projectId,
            [
                'contain' => [
                    'Answers',
                    'Categories',
                    'FundingCycles',
                    'Images' => function (\Cake\Database\Query $q) {
                        return $q->orderByAsc('weight');
                    },
                    'Users',
                    'Reports' => function (Query $query) {
                        return $query->select(['id', 'project_id']);
                    },
                    'Notes' => function (Query $query) {
                        return $query->find('notInternal');
                    },
                ]
            ]
        );
    }

    /**
     * Modifies a query to return the votable projects for the specified funding cycle
     *
     * @param \Cake\ORM\Query $query
     * @param array $options Including 'funding_cycle_id'
     * @return \Cake\ORM\Query
     */
    public function findEligibleForVoting(Query $query, array $options): Query
    {
        return $query
            ->find('notDeleted')
            ->where([
                'Projects.funding_cycle_id' => $options['funding_cycle_id'],
                'Projects.status_id' => Project::STATUS_ACCEPTED,
            ]);
    }

    /**
     * Modifies a query to return the votable projects for the specified funding cycle, including only the
     * necessary fields
     *
     * @param \Cake\ORM\Query $query
     * @param array $options Including 'funding_cycle_id'
     * @return \Cake\ORM\Query
     */
    public function findForVoting(Query $query, array $options)
    {
        return $query
            ->find('eligibleForVoting', funding_cycle_id: $options['funding_cycle_id'])
            ->select([
                'Projects.accept_partial_payout',
                'Projects.amount_requested',
                'Projects.category_id',
                'Projects.description',
                'Projects.id',
                'Projects.title',
                'Projects.user_id',
                'Projects.funding_cycle_id',
            ])
            ->contain([
                'Answers' => function (Query $q) {
                    return $q
                        ->select([
                            'Answers.answer',
                            'Answers.project_id',
                            'Answers.id',
                            'Answers.question_id',
                        ])
                        ->contain([
                            'Questions' => function (Query $q) {
                                return $q->select([
                                    'Questions.id',
                                    'Questions.question',
                                    'Questions.weight',
                                ]);
                            }
                        ]);
                },
                'Categories' => function (Query $q) {
                    return $q->select([
                        'Categories.id',
                        'Categories.name',
                    ]);
                },
                'Images' => function (Query $q) {
                    return $q->select([
                        'Images.project_id',
                        'Images.filename',
                        'Images.id',
                        'Images.weight',
                    ]);
                },
                'Users' => function (Query $q) {
                    return $q->select([
                        'Users.id',
                        'Users.name',
                    ]);
                },
                'FundingCycles' => function (Query $q) {
                    // The intention here is "select all", but columns must be listed explicitly
                    return $q->select([
                        'FundingCycles.id',
                        'FundingCycles.application_begin',
                        'FundingCycles.application_end',
                        'FundingCycles.resubmit_deadline',
                        'FundingCycles.vote_begin',
                        'FundingCycles.vote_end',
                        'FundingCycles.funding_available',
                        'FundingCycles.is_finalized'
                    ]);
                },
            ])
            ->orderByAsc('Projects.title');
    }

    /**
     * Returns projects that have not yet been finalized (finished giving reports and presumably have finished paying
     * their loans)
     *
     * @param Query $query
     * @return Query
     */
    public function findNotFinalized(Query $query)
    {
        return $query->where(['is_finalized' => false]);
    }

    /**
     * Returns projects with awarded and unpaid loans (trusting is_repaid to be accurate)
     *
     * @param Query $query
     * @return Query
     */
    public function findWithOutstandingLoan(Query $query)
    {
        return $query
            ->find('loanRecipients')
            ->where(['Projects.is_repaid' => false]);
    }

    /**
     * Normalizes line breaks so that string lengths match what the browser enforced with `maxlength`
     *
     * Browsers count a textarea line break as one character but submit it as CRLF (two characters)
     *
     * @param \Cake\Event\Event $event Event
     * @param \ArrayObject $data Request data
     * @param \ArrayObject $options Options
     * @return void
     */
    public function beforeMarshal(Event $event, ArrayObject $data, ArrayObject $options): void
    {
        if (isset($data['description']) && is_string($data['description'])) {
            $data['description'] = str_replace("\r\n", "\n", $data['description']);
        }
    }

    public function afterSave(Event $event, EntityInterface $entity, ArrayObject $options): void
    {
        /** @var Project $entity */
        if ($entity->status_id == Project::STATUS_UNDER_REVIEW && (
            $entity->isNew() || $entity->statusWasJustChangedTo(Project::STATUS_UNDER_REVIEW)
        )) {
            $entity->dispatchSubmittedEvent();
        } elseif ($entity->statusWasJustChangedTo(Project::STATUS_WITHDRAWN)) {
            $entity->dispatchWithdrawnEvent();
        }
    }

    /**
     * "Soft-deletes" a project, saving it with the "deleted" status
     *
     * @param Project $project
     * @return boolean
     */
    public function markDeleted(Project $project)
    {
        if ($this->updateStatus($project->id, Project::STATUS_DELETED)) {
            $project->dispatchMarkedDeletedEvent();

            return true;
        }

        return false;
    }

    /**
     * @param int $projectId
     * @param array{contain?: array<string>} $options
     * @return Project
     */
    public function getNotDeleted(int $projectId, array $options = []): Project
    {
        $project = $this->get($projectId, contain: $options['contain'] ?? []);
        if ($project->isDeleted()) {
            throw new RecordNotFoundException('Project not found');
        }
        return $project;
    }

    /**
     * Modifies a query to exclude soft-deleted projects
     *
     * @param Query $query
     * @param array $options
     * @return Query
     */
    public function findNotDeleted(Query $query, array $options)
    {
        return $query->where(['Projects.status_id !=' => Project::STATUS_DELETED]);
    }

    public function setProjectAwardedDate(int $projectId, Date $date): void
    {
        $project = $this->get($projectId);

        // Return early if there's no change
        if ($project->loan_awarded_date && $project->loan_awarded_date->equals($date)) {
            return;
        }

        // Throw an error if an already-set date is being updated
        if ($project->loan_awarded_date) {
            $alert = new ErrorAlert();
            $alert->send(sprintf(
                'Update to loan awarded date for project %s blocked because it\'s already been set. Details: %s',
                $projectId,
                print_r($project->getErrors(), true)
            ));
            return;
        }

        // Otherwise, set the date
        $project->loan_awarded_date = new Date($date);
        if (!$this->save($project)) {
            $alert = new ErrorAlert();
            $alert->send(sprintf(
                'Failed to set loan awarded date for project %s. Details: %s',
                $projectId,
                print_r($project->getErrors(), true)
            ));
        }
    }

    public function setProjectAsFinalized($projectId): void
    {
        $project = $this->get($projectId);
        $project->is_finalized = true;
        if (!$this->save($project)) {
            $alert = new ErrorAlert();
            $alert->send(sprintf(
                'Failed to set project %s as finalized. Details: %s',
                $projectId,
                print_r($project->getErrors(), true)
            ));
        }
    }

    public function userHasPendingOrAwardedLoans(int $userId): bool
    {
        return $this
            ->find('notDeleted')
            ->where([
                'user_id' => $userId,
                'status_id IN' => [
                    Project::STATUS_AWARDED_NOT_YET_DISBURSED,
                    Project::STATUS_AWARDED_AND_DISBURSED,
                ],
            ])
            ->all()
            ->count() > 0;
    }

    public function userHasReportableProjects(int $userId): bool
    {
        $count = $this
            ->find('notDeleted')
            ->find('reportableForUser', userId: $userId)
            ->all()
            ->count();
        return $count > 0;
    }

    public function findReportableForUser(Query $query, array $options)
    {
        return $query
            ->find('notDeleted')
            ->where([
                'user_id' => $options['userId'],
                'status_id' => Project::STATUS_AWARDED_AND_DISBURSED,
                'is_finalized' => false,
            ]);
    }

    /**
     * Updates the status of a project and validates that the new status is one that is allowed to follow the current status
     *
     * @param int $projectId
     * @param int $statusId
     * @return bool
     */
    public function updateStatus(int $projectId, int $statusId): bool
    {
        $project = $this->getNotDeleted($projectId);
        if ($project->status_id == $statusId) {
            return true;
        }

        $validStatuses = Project::getValidStatusOptions($project->status_id);
        if (!in_array($statusId, $validStatuses)) {
            (new ErrorAlert())
                ->send('Cannot update project ' . $projectId . ' from ' . $project->status_id . ' to ' . $statusId);
            return false;
        }
        $project->status_id = $statusId;
        if ($this->save($project)) {
            return true;
        }
        return false;
    }

    public function findLoanRecipients(Query $query)
    {
        return $query
            ->where(['Projects.status_id' => Project::STATUS_AWARDED_AND_DISBURSED]);
    }

    /**
     * Finds projects that aren't associated with any of a specific type of nudge within a certain time frame
     *
     * @param Query $query
     * @param array $options nudgeType int or int[] and threshold (string referencing a past time, e.g. '-1 month')
     * @return Query
     */
    public function findWithoutRecentNudge(Query $query, array $options): Query
    {
        $nudgeTypes = $options['nudgeType'] ?? null;
        $threshold = $options['threshold'] ?? null;

        if (!$nudgeTypes) {
            throw new \InvalidArgumentException('nudgeType not provided');
        }
        if (!$threshold) {
            throw new \InvalidArgumentException('findWithoutRecentNudge threshold not provided');
        }
        if (!is_array($nudgeTypes)) {
            $nudgeTypes = [$nudgeTypes];
        }

        return $query
            ->notMatching('Nudges', function (Query $q) use ($nudgeTypes, $threshold) {
                return $q->where([
                    'Nudges.type IN' => $nudgeTypes,
                    'Nudges.created >' => new Date($threshold),
                ]);
            });
    }

    /**
     * Finds projects that aren't associated with any of a specific type of nudge
     *
     * Intended to be used for one-time nudges
     *
     * @param Query $query
     * @param array $options nudgeType int or int[]
     * @return Query
     */
    public function findWithoutNudge(Query $query, array $options): Query
    {
        $nudgeTypes = $options['nudgeType'] ?? null;
        if (!$nudgeTypes) {
            throw new \InvalidArgumentException('nudgeType not provided');
        }
        if (!is_array($nudgeTypes)) {
            $nudgeTypes = [$nudgeTypes];
        }

        return $query
            ->notMatching('Nudges', function (Query $q) use ($nudgeTypes) {
                return $q->where([
                    'Nudges.type IN' => $nudgeTypes,
                ]);
            });
    }

    public function userHasProjects(int $id)
    {
        return $this
            ->find('notDeleted')
            ->where(['user_id' => $id])
            ->all()
            ->count() > 0;
    }

    /**
     * Finds projects that haven't had any new reports submitted within a certain time frame
     *
     * @param Query $query
     * @param array $options Includes `threshold` (string referencing a past time, e.g. '-1 month')
     * @return Query
     */
    public function findWithoutRecentReports(Query $query, array $options): Query
    {
        $threshold = $options['threshold'] ?? null;
        if (!$threshold) {
            throw new \InvalidArgumentException('findWithoutRecentReports threshold not provided');
        }

        return $query
            ->notMatching('Reports', function (Query $q) use ($threshold) {
                return $q->where([
                    'Reports.created >' => new Date($threshold),
                ]);
            });
    }

    /**
     * Modifies a query to find projects who are close to their next deadline for submitting a report
     * (have an 11+ month old loan and have not submitted a report in 11 months)
     *
     * @param Query $query
     * @param array $options
     * @return Query
     */
    public function findWithReportAlmostDue(Query $query, array $options): Query
    {
        $threshold = '-11 months';

        return $query
            ->find('withoutRecentReports', threshold: $threshold)
            ->where(['Projects.loan_awarded_date <' => new Date($threshold)]);
    }

    /**
     * Excludes projects who became disqualified due to failing to submit a report before a deadline
     *
     * Mirrors ReportsTable::getDeadlineForNextReport(), where the deadline is one year after the later of the loan
     * award date and the last report, so the deadline is still upcoming if either of those is less than a year old
     *
     * @param Query $query
     * @return Query
     */
    public function findWithReportDeadlineNotPassed(Query $query): Query
    {
        $recentReports = $this->Reports
            ->find()
            ->select(['Reports.id'])
            ->where(function (QueryExpression $exp) {
                return $exp->equalFields('Reports.project_id', 'Projects.id');
            })
            ->where(['Reports.created >' => new DateTime('-12 months')]);

        return $query->where([
            'OR' => [
                'Projects.loan_awarded_date >' => new Date('-12 months'),
                function (QueryExpression $exp) use ($recentReports) {
                    return $exp->exists($recentReports);
                },
            ],
        ]);
    }

    /**
     * @param Query $query
     * @return Query
     */
    public function findAwardedInLastYearAndUnpaid(Query $query): Query
    {
        return $query
            ->find('notDeleted')
            ->where([
                'Projects.loan_awarded_date >=' => new Date('-12 months'),
                'Projects.status_id' => Project::STATUS_AWARDED_AND_DISBURSED,
                'Projects.is_repaid' => false,
            ])
            ->orderByDesc('Projects.loan_awarded_date');
    }

    /**
     * Excludes projects whose loan award date and last report date are both at least two years old
     *
     * @param Query $query
     * @return Query
     */
    public function findWithActivityInLastTwoYears(Query $query): Query
    {
        $threshold = new Date('-2 years');

        $recentReports = $this->Reports
            ->find()
            ->select(['Reports.id'])
            ->where(function (QueryExpression $exp) {
                return $exp->equalFields('Reports.project_id', 'Projects.id');
            })
            ->where(['Reports.created >' => $threshold]);

        return $query->where([
            'OR' => [
                'Projects.loan_awarded_date >' => $threshold,
                function (QueryExpression $exp) use ($recentReports) {
                    return $exp->exists($recentReports);
                },
            ],
        ]);
    }
}
