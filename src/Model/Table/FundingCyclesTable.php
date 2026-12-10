<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\FundingCycle;
use Cake\Core\Configure;
use Cake\Database\Expression\QueryExpression;
use Cake\ORM\Query;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\ResultSet;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * FundingCycles Model
 *
 * @property \App\Model\Table\ProjectsTable&\Cake\ORM\Association\HasMany $Projects
 * @property \App\Model\Table\VotesTable&\Cake\ORM\Association\HasMany $Votes
 * @method \App\Model\Entity\FundingCycle get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\FundingCycle newEntity(array $data, array $options = [])
 * @method \App\Model\Entity\FundingCycle[] newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\FundingCycle|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\FundingCycle saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\FundingCycle patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \App\Model\Entity\FundingCycle[] patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\FundingCycle findOrCreate(SelectQuery|callable|array $search, ?callable $callback = null, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @method \App\Model\Entity\FundingCycle[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\FundingCycle>|false saveMany(iterable $entities, array $options = [])
 * @method \App\Model\Entity\FundingCycle newEmptyEntity()
 * @method \App\Model\Entity\FundingCycle[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\FundingCycle> saveManyOrFail(iterable $entities, array $options = [])
 * @method \App\Model\Entity\FundingCycle[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\FundingCycle>|false deleteMany(iterable $entities, array $options = [])
 * @method \App\Model\Entity\FundingCycle[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\FundingCycle> deleteManyOrFail(iterable $entities, array $options = [])
 * @extends \Cake\ORM\Table<array{Timestamp: \Cake\ORM\Behavior\TimestampBehavior}>
 */
class FundingCyclesTable extends Table
{
    const GROUP_VOTING = 'Currently voting';
    const GROUP_PAST = 'Past';
    const GROUP_APPLYING = 'Taking applications';
    const GROUP_UPCOMING = 'Upcoming';
    const GROUP_AWAITING_VOTING = 'Awaiting voting';

    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('funding_cycles');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->hasMany('Projects', [
            'foreignKey' => 'funding_cycle_id',
        ]);
        $this->hasMany('Votes', [
            'foreignKey' => 'funding_cycle_id',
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
            ->dateTime('application_begin')
            ->requirePresence('application_begin', 'create')
            ->allowEmptyDateTime('application_begin', 'Required', false)
            ->add(
                'application_begin',
                'custom',
                [
                    'rule' => [$this, 'applicationBeginEnd'],
                    'message' => 'Application must begin before it ends',
                ],
            );

        $validator
            ->dateTime('application_end')
            ->requirePresence('application_end', 'create')
            ->allowEmptyDateTime('application_end', 'Required', false)
            ->add(
                'application_end',
                'custom',
                [
                    'rule' => [$this, 'applicationBeginEnd'],
                    'message' => 'Application must end after it begins',
                ],
            );

        $validator
            ->dateTime('vote_begin')
            ->requirePresence('vote_begin', 'create')
            ->allowEmptyDateTime('vote_begin', 'Required', false)
            ->add(
                'vote_begin',
                'custom',
                [
                    'rule' => [$this, 'voteBeginEnd'],
                    'message' => 'Voting must begin before it ends',
                ],
            );


        $validator
            ->dateTime('vote_end')
            ->requirePresence('vote_end', 'create')
            ->allowEmptyDateTime('vote_end', 'Required', false)
            ->add(
                'vote_end',
                'custom',
                [
                    'rule' => [$this, 'voteBeginEnd'],
                    'message' => 'Voting must end after it begins',
                ],
            );

        $validator
            ->dateTime('resubmit_deadline')
            ->requirePresence('resubmit_deadline', 'create')
            ->allowEmptyDateTime('resubmit_deadline', 'Required', false)
            ->add(
                'resubmit_deadline',
                'custom',
                [
                    'rule' => [$this, 'resubmitDeadline'],
                    'message' => 'Resubmit deadline must be between the application deadline and the beginning of voting',
                ],
            );

        $validator
            ->integer('funding_available')
            ->requirePresence('funding_available', 'create')
            ->notEmptyString('funding_available');

        $validator
            ->boolean('is_finalized');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            function (FundingCycle $entity, $options) {
                if (Configure::read('allowCycleOverlap')) {
                    return true;
                }
                $fundingCycle = $this
                    ->find()
                    ->where([
                        'id !=' => $entity->id ?? 0,
                        'OR' => [
                            [
                                'application_begin <=' => $entity->application_begin,
                                'application_end >=' => $entity->application_begin,
                            ],
                            [
                                'application_begin <=' => $entity->application_end,
                                'application_end >=' => $entity->application_end,
                            ]
                        ]
                    ])
                    ->first();
                if (!$fundingCycle) {
                    return true;
                }
                return 'Application period overlaps with funding cycle #' . $fundingCycle->id;
            },
            'applicationPeriodDoesntOverlap',
            ['errorField' => 'application_begin']
        );

        $rules->add(
            function (FundingCycle $entity, $options) {
                if (Configure::read('allowCycleOverlap')) {
                    return true;
                }
                $fundingCycle = $this
                    ->find()
                    ->where([
                        'id !=' => $entity->id ?? 0,
                        'OR' => [
                            [
                                'vote_begin <=' => $entity->vote_begin,
                                'vote_end >=' => $entity->vote_begin,
                            ],
                            [
                                'vote_begin <=' => $entity->vote_end,
                                'vote_end >=' => $entity->vote_end,
                            ]
                        ]
                    ])
                    ->first();
                if (!$fundingCycle) {
                    return true;
                }
                return 'Voting period overlaps with funding cycle #' . $fundingCycle->id;
            },
            'votingPeriodDoesntOverlap',
            ['errorField' => 'vote_begin']
        );

        return $rules;
    }

    /**
     * @param \Cake\I18n\DateTime $data
     * @param array $context
     * @return bool
     */
    public function applicationBeginEnd($data, $context)
    {
        return new \Cake\I18n\DateTime($context['data']['application_begin']) < new \Cake\I18n\DateTime($context['data']['application_end']);
    }

    /**
     * @param \Cake\I18n\DateTime $data
     * @param array $context
     * @return bool
     */
    public function voteBeginEnd($data, $context)
    {
        return new \Cake\I18n\DateTime($context['data']['vote_begin']) < new \Cake\I18n\DateTime($context['data']['vote_end']);
    }

    /**
     * @param \Cake\I18n\DateTime $data
     * @param array $context
     * @return bool
     */
    public function resubmitDeadline($data, $context)
    {
        $resubmit = new \Cake\I18n\DateTime($context['data']['resubmit_deadline']);
        return $resubmit > new \Cake\I18n\DateTime($context['data']['application_end'])
            && $resubmit < new \Cake\I18n\DateTime($context['data']['vote_begin']);
    }

    /**
     * Modifies a query to return funding cycles that have started accepting applications and have not been finalized
     *
     * @param SelectQuery $query
     * @return SelectQuery
     */
    public function findCurrent(SelectQuery $query): SelectQuery
    {
        return $query
            ->where(['FundingCycles.application_begin <=' => date('Y-m-d H:i:s')])
            ->where(['FundingCycles.is_finalized' => false]);
    }

    /**
     * Modifies a query to return the funding cycle that is currently accepting applications
     *
     * @param \Cake\ORM\Query $query
     * @return \Cake\ORM\Query
     */
    public function findCurrentApplying(Query $query)
    {
        $now = date('Y-m-d H:i:s');

        return $query
            ->where(['FundingCycles.application_begin <=' => $now])
            ->where(['FundingCycles.application_end >=' => $now]);
    }

    /**
     * Modifies a query to return funding cycles that begin accepting applications in the future
     *
     * @param \Cake\ORM\Query $query
     * @return \Cake\ORM\Query
     */
    public function findFuture(Query $query)
    {
        return $query->where(['FundingCycles.application_begin >=' => date('Y-m-d H:i:s')]);
    }

    /**
     * Modifies a query to return finalized funding cycles
     *
     * @param SelectQuery $query
     * @return SelectQuery
     */
    public function findPast(SelectQuery $query): SelectQuery
    {
        return $query->where(['FundingCycles.is_finalized' => true]);
    }

    /**
     * Modifies a query to return all funding cycles whose voting periods end in the future
     *
     * @param \Cake\ORM\Query $query
     * @return \Cake\ORM\Query
     */
    public function findCurrentAndFuture(Query $query)
    {
        $now = date('Y-m-d H:i:s');

        return $query
            ->where(['FundingCycles.vote_end >=' => $now]);
    }

    /**
     * Modifies a query to return the funding cycle that is currently accepting votes
     *
     * @param \Cake\ORM\Query $query
     * @return \Cake\ORM\Query
     */
    public function findCurrentVoting(Query $query)
    {
        $now = date('Y-m-d H:i:s');

        return $query
            ->where(['FundingCycles.vote_begin <=' => $now])
            ->where(['FundingCycles.vote_end >=' => $now]);
    }

    /**
     * Modifies a query to return the funding cycle that will be accepting votes next
     *
     * @param \Cake\ORM\Query $query
     * @return \Cake\ORM\Query
     */
    public function findNextVoting(Query $query)
    {
        $now = date('Y-m-d H:i:s');

        return $query
            ->where(['FundingCycles.vote_begin >' => $now])
            ->orderByAsc('FundingCycles.vote_begin');
    }

    /**
     * Modifies a query to return the funding cycle with the soonest future application deadline
     *
     * @param \Cake\ORM\Query $query
     * @return \Cake\ORM\Query
     */
    public function findNextApplying(Query $query)
    {
        $now = date('Y-m-d H:i:s');

        return $query
            ->find('orderedAsc')
            ->where(['FundingCycles.application_end >' => $now]);
    }

    public function getCurrentVotingInfo()
    {
        $cycle = $this
            ->find('currentVoting')
            ->first();
        if (!$cycle) {
            return null;
        }

        $projectCount = $this->Projects
            ->find('notDeleted')
            ->find('forVoting', funding_cycle_id: $cycle->id)
            ->all()
            ->count();

        return compact('cycle', 'projectCount');
    }

    /**
     * Takes an array of funding cycles and groups them into categories based on what phase they're currently in
     *
     * @param FundingCycle[]|ResultSet $fundingCycles
     * @return null[]|FundingCycle[][]
     */
    static public function groupCycles($fundingCycles)
    {
        $groupedCycles = [];
        foreach ($fundingCycles as $fundingCycle) {
            if ($fundingCycle->isCurrentlyVoting()) {
                $group = self::GROUP_VOTING;
            } elseif ($fundingCycle->votingHasPassed()) {
                $group = self::GROUP_PAST;
            } elseif ($fundingCycle->isCurrentlyApplying()) {
                $group = self::GROUP_APPLYING;
            } elseif ($fundingCycle->awaitingApplicationPeriod()) {
                $group = self::GROUP_UPCOMING;
            } else {
                $group = self::GROUP_AWAITING_VOTING;
            }
            $groupedCycles[$group][] = $fundingCycle;
        }
        return [
            self::GROUP_UPCOMING => $groupedCycles[self::GROUP_UPCOMING] ?? null,
            self::GROUP_APPLYING => $groupedCycles[self::GROUP_APPLYING] ?? null,
            self::GROUP_AWAITING_VOTING => $groupedCycles[self::GROUP_AWAITING_VOTING] ?? null,
            self::GROUP_VOTING => $groupedCycles[self::GROUP_VOTING] ?? null,
            self::GROUP_PAST => $groupedCycles[self::GROUP_PAST] ?? null,
        ];
    }

    /**
     * Modifies a query to sort funding cycles by application deadline, ascending
     *
     * @param \Cake\ORM\Query $query
     * @return \Cake\ORM\Query
     */
    public function findOrderedAsc(Query $query)
    {
        return $query->orderByAsc('FundingCycles.application_end');
    }

    /**
     * Modifies a query to sort funding cycles by application deadline, descending
     *
     * @param \Cake\ORM\Query $query
     * @return \Cake\ORM\Query
     */
    public function findOrderedDesc(Query $query)
    {
        return $query->orderByDesc('FundingCycles.application_end');
    }

    /**
     * Returns cycles whose voting period began sometime in the last 24 hours
     *
     * Due to timezones, this may have unexpected results if used in scripts that run at around midnight, but it should
     * accurately reflect "today" if run during business hours.
     *
     * @param \Cake\ORM\Query $query
     * @param array $options Including 'funding_cycle_id'
     * @return \Cake\ORM\Query
     */
    public function findVotingBeganToday(Query $query, array $options)
    {
        return $query
            ->where(function (QueryExpression $exp) {
                return $exp
                    ->lt('vote_begin', date('Y-m-d H:i:s'))
                    ->gt('vote_begin', date('Y-m-d H:i:s', strtotime('-1 day')));
            });
    }

    /**
     * Alters a query to return funding cycles that have not yet been finalized and whose voting period has ended
     *
     * @param Query $query
     * @return Query
     */
    public function findNeedsAwarding(Query $query): Query
    {
        return $query
            ->where(['is_finalized' => false])
            ->where(function (QueryExpression $exp) {
                return $exp->lt('vote_end', date('Y-m-d H:i:s'));
            });
    }
}
