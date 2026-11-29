<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Alert\Alert;
use App\Alert\ErrorAlert;
use App\Model\Entity\FundingCycle;
use App\Model\Entity\Project;
use App\Model\Entity\Transaction;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Event\Event;
use Cake\Http\Exception\NotFoundException;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Cake\Validation\Validator;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Transactions Model
 *
 * @property \App\Model\Table\ProjectsTable&\Cake\ORM\Association\BelongsTo $Projects
 *
 * @method \App\Model\Entity\Transaction newEmptyEntity()
 * @method \App\Model\Entity\Transaction newEntity(array $data, array $options = [])
 * @method \App\Model\Entity\Transaction[] newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Transaction get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Transaction findOrCreate(\Cake\ORM\Query\SelectQuery|callable|array $search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\Transaction patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \App\Model\Entity\Transaction[] patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Transaction|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Transaction saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Transaction[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Transaction>|false saveMany(iterable $entities, array $options = [])
 * @method \App\Model\Entity\Transaction[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Transaction> saveManyOrFail(iterable $entities, array $options = [])
 * @method \App\Model\Entity\Transaction[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Transaction>|false deleteMany(iterable $entities, array $options = [])
 * @method \App\Model\Entity\Transaction[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Transaction> deleteManyOrFail(iterable $entities, array $options = [])
 *
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @extends \Cake\ORM\Table<array{Timestamp: \Cake\ORM\Behavior\TimestampBehavior}>
 */
class TransactionsTable extends Table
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

        $this->setTable('transactions');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Projects', [
            'foreignKey' => 'project_id',
        ]);

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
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
        $types = array_keys(Transaction::getTypes());
        $validator
            ->integer('type')
            ->requirePresence('type', 'create')
            ->inList('type', $types)
            ->range('type', [min($types), max($types)])
            ->notEmptyString('type');

        $validator
            ->decimal('amount_gross')
            ->notEmptyString('amount_gross');

        $validator
            ->decimal('amount_net')
            ->notEmptyString('amount_net');

        $validator
            ->integer('project_id')
            ->allowEmptyString('project_id');

        $validator
            ->scalar('meta')
            ->allowEmptyString('meta');

        $validator
            ->dateTime('date')
            ->requirePresence('date', 'create');

        $validator
            ->scalar('name')
            ->allowEmptyString('name')
            ->maxLength('name', 100);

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
        $rules->add($rules->existsIn('project_id', 'Projects'), ['errorField' => 'project_id']);
        $rules->add(
            $rules->isUnique(
                ['stripe_event_id'],
                'A transaction matching this Stripe event ID has already been recorded'
            )
        );
        $rules->add(
            $rules->isUnique(
                ['stripe_charge_id'],
                'A transaction matching this Stripe charge ID has already been recorded'
            )
        );

        return $rules;
    }

    /**
     * Saves a payment
     *
     * Assumes that this is a donation and not a loan repayment.
     * TODO: Check metadata for project_id and update type and project_id as appropriate
     *
     * @param \Stripe\Charge $charge
     * @param string|null $stripeEventId
     * @return Transaction|false
     */
    public function addPayment(\Stripe\Charge $charge, ?string $stripeEventId = null): Transaction|false
    {
        $transactionType = isset($charge->metadata['transactionType'])
            ? (int)$charge->metadata['transactionType']
            : null;
        $isValidType = $transactionType
            && in_array($transactionType, [Transaction::TYPE_DONATION, Transaction::TYPE_LOAN_REPAYMENT]);
        if (!$isValidType) {
            self::logStripeError(sprintf(
                'Invalid transaction type for charge %s. Metadata: %s. Type will be recorded as a donation.',
                $charge->id,
                json_encode($charge->metadata)
            ));
            $transactionType = Transaction::TYPE_DONATION;
        }

        // Might be null if the balance transaction hasn't been processed yet, in which case a charge.updated webhook
        // request will be sent later to update the net amount
        $netAmount = self::getNetAmountFromCharge($charge);
        $finalized = $netAmount !== null;

        $data = [
            'amount_gross' => $charge->amount_captured,
            'amount_net' => $netAmount ?? $charge->amount_captured,
            'date' => new DateTime(),
            'meta' => json_encode($charge),
            'name' => $charge->metadata['name'] ?? null,
            'project_id' => isset($charge->metadata['projectId']) ? (int)$charge->metadata['projectId'] : null,
            'type' => $transactionType,
        ];
        $transaction = $this->newEntity($data);
        $transaction->user_id = isset($charge->metadata['userId']) ? (int)$charge->metadata['userId'] : null;
        $transaction->stripe_event_id = $stripeEventId;
        $transaction->stripe_charge_id = $charge->id;
        $transaction->finalized = $finalized;
        if ($this->save($transaction)) {
            return $transaction;
        }
        self::logStripeError(
            "Can't save charge.\nData: " . print_r($data, true)
            . "\nError details: " . print_r($transaction->getErrors(), true),
        );
        return false;
    }

    /**
     * Fills in the missing net amount of a previously recorded transaction, using a charge.updated webhook's charge
     *
     * Stripe sends charge.updated when a charge's balance_transaction is populated after the charge.succeeded webhook
     * has already been received. Transactions whose net amount is already finalized are left alone.
     *
     * @param \Stripe\Charge $charge
     * @return bool True if there is nothing to do or the transaction was updated, false if an error occurred
     * @throws NotFoundException If the charge has no matching transaction record
     */
    public function updateNetAmountFromCharge(\Stripe\Charge $charge): bool
    {
        /** @var \App\Model\Entity\Transaction|null $transaction */
        $transaction = $this
            ->find()
            ->where(['stripe_charge_id' => $charge->id])
            ->first();
        if (!$transaction) {
            $msg = "Charge $charge->id has no matching transaction record, so its net amount could not be updated.";
            self::logStripeError($msg . ' Returning a 404 response to prompt Stripe to retry the webhook later.');
            throw new NotFoundException($msg);
        }

        if ($transaction->finalized) {
            return true;
        }

        $netAmount = self::getNetAmountFromCharge($charge);
        if ($netAmount === null) {
            return false;
        }

        $transaction->amount_net = $netAmount;
        $transaction->finalized = true;
        if ($this->save($transaction)) {
            return true;
        }

        self::logStripeError(
            "Can't update net amount for transaction #$transaction->id (charge $charge->id).\nError details: "
            . print_r($transaction->getErrors(), true)
        );
        return false;
    }

    /**
     * Returns the net amount of the specified charge, or NULL if it can't be determined
     *
     * The balance transaction is not always populated in the payload of a charge.succeeded webhook, so if it's missing,
     * the charge is re-fetched from Stripe with the balance transaction expanded.
     *
     * @param \Stripe\Charge $charge
     * @return int|null
     */
    public static function getNetAmountFromCharge(\Stripe\Charge $charge): ?int
    {
        $balanceTransaction = $charge->balance_transaction;

        // If it's missing, fetch it
        if (!$balanceTransaction) {
            $stripe = new StripeClient(Configure::read('Stripe.secret_key'));
            try {
                $charge = $stripe->charges->retrieve($charge->id, ['expand' => ['balance_transaction']]);
            } catch (ApiErrorException $e) {
                self::logStripeError(sprintf(
                    'Failed to re-fetch charge %s to find its balance transaction. Details: %s',
                    $charge->id,
                    $e->getMessage()
                ));
                return null;
            }
            $balanceTransaction = $charge->balance_transaction;
        }

        // If it's still missing, log an error and return null
        if (!$balanceTransaction) {
            self::logStripeError(sprintf(
                'Charge %s has no balance transaction, so its net amount could not be determined.',
                $charge->id
            ));
            return null;
        }

        // If it's an expanded object, return its net amount
        if ($balanceTransaction instanceof \Stripe\BalanceTransaction) {
            return $balanceTransaction->net;
        }

        // Otherwise, it's a balance transaction ID
        return self::getNetAmountFromBalanceTransaction($balanceTransaction);
    }

    /**
     * Returns the net amount of the specified balance transaction, or NULL if there's an error
     *
     * @param string $balanceTransactionId
     * @return int|null
     */
    public static function getNetAmountFromBalanceTransaction(string $balanceTransactionId): ?int
    {
        $stripe = new StripeClient(Configure::read('Stripe.secret_key'));
        try {
            $balanceTransaction = $stripe->balanceTransactions->retrieve($balanceTransactionId, []);
            return $balanceTransaction->net;
        } catch (ApiErrorException $e) {
            self::logStripeError(sprintf(
                'Failed to fetch net amount for balance transaction %s. Details: %s',
                $balanceTransactionId,
                $e->getMessage()
            ));
            return null;
        }
    }

    public static function logStripeError($msg): void
    {
        Log::write(
            LOG_ERR,
            $msg,
            ['scope' => 'stripe']
        );

        ErrorAlert::send($msg);
    }

    protected function findForProject($query, $options)
    {
        return $this
            ->find()
            ->where(['project_id' => $options['project_id']])
            ->orderByAsc('created');
    }

    private function sendNewTransactionAlert(Transaction $transaction): void
    {
        $alert = new Alert();
        $alert->addLine(sprintf(
            '<%s|Transaction #%s> %s',
            Router::url(
                [
                    'prefix' => 'Admin',
                    'controller' => 'Transactions',
                    'action' => 'view',
                    'id' => $transaction->id
                ],
                true
            ),
            $transaction->id,
            $transaction->isNew() ? 'saved' : 'updated'
        ));

        $details = ['Transaction type: ' . $transaction->type_name];
        if ($transaction->amount_net == $transaction->amount_gross) {
            $details[] = 'Amount: ' . $transaction->dollar_amount_gross_formatted;
        } else {
            $details[] = 'Amount (gross): ' . $transaction->dollar_amount_gross_formatted;
            $details[] = 'Amount (net): ' . $transaction->dollar_amount_net_formatted;
        }
        if ($transaction->project_id) {
            $projectsTable = TableRegistry::getTableLocator()->get('Projects');
            try {
                $project = $projectsTable->get($transaction->project_id);
                $projectDetail = sprintf(
                    'Project: <%s|%s>',
                    Router::url(
                        [
                            'prefix' => 'Admin',
                            'controller' => 'Projects',
                            'action' => 'review',
                            'id' => $transaction->project_id,
                        ],
                        true
                    ),
                    $project->title,
                );
            } catch (RecordNotFoundException $e) {
                $projectDetail = "Project: (invalid project #{$transaction->project_id}) selected)";
            }
            $details[] = $projectDetail;
        }
        $alert->addList($details);
        $alert->send(Alert::TYPE_TRANSACTIONS);
    }

    /**
     * @param Event $event
     * @param \App\Model\Entity\Transaction $entity
     * @param $options
     * @return void
     */
    public function afterSave(Event $event, EntityInterface $entity, $options): void
    {
        $this->sendNewTransactionAlert($entity);

        // If this is a loan disbursement, update the project's awarded date and status
        if ($entity->type == Transaction::TYPE_LOAN) {
            $projectsTable = TableRegistry::getTableLocator()->get('Projects');

            // Convert from DateTime to Date
            $awardedDate = new Date($entity->date->format('Y-m-d'));

            $projectsTable->setProjectAwardedDate($entity->project_id, $awardedDate);
            $projectsTable->updateStatus($entity->project_id, Project::STATUS_AWARDED_AND_DISBURSED);
        }

        // If the loan is now fully repaid, mark it as such
        if ($entity->type == Transaction::TYPE_LOAN_REPAYMENT) {
            $projectsTable = TableRegistry::getTableLocator()->get('Projects');
            try {
                $project = $projectsTable->get($entity->project_id);
                if ($project->is_repaid) {
                    return;
                }
                $balance = $project->getLoanBalance();
                if ($balance <= 0) {
                    $this->sendLoanRepaidAlert($project);
                    $project->is_repaid = true;
                    $projectsTable->save($project);
                }
            } catch (RecordNotFoundException $e) {
                Log::error("Project with ID {$entity->project_id} not found for repayment transaction.");
            }
        }
    }

    private function sendLoanRepaidAlert(Project $project): void
    {
        $alert = new Alert();
        $alert->addLine("The loan for $project->title has been fully repaid 🎉");
        $alert->send(Alert::TYPE_TRANSACTIONS);
    }

    /**
     * @param int $projectId
     * @return \Cake\Datasource\ResultSetInterface|Transaction[]
     */
    public function getRepaymentsForProject(int $projectId)
    {
        return $this->find()
            ->where([
                'project_id' => $projectId,
                'type' => Transaction::TYPE_LOAN_REPAYMENT,
            ])
            ->orderBy(['date' => 'DESC'])
            ->all();
    }

    /**
     * Returns data to populate the loan history bar chart
     *
     * @return array<array{date: \Cake\I18n\DateTime, loansOutstanding: float, loansRepaid: float}>
     */
    public function getLoanHistory()
    {
        $fundingCyclesTable = $this->Projects->FundingCycles;
        $fundingCycles = $fundingCyclesTable
            ->find()
            ->select(['id', 'vote_end'])
            ->where(['FundingCycles.is_finalized' => true])
            ->contain([
                'Projects' => function (SelectQuery $q) {
                    return $q
                        ->select(['id', 'funding_cycle_id'])
                        ->contain([
                            'Transactions' => function (SelectQuery $q) {
                                return $q
                                    ->select(['amount_net', 'project_id', 'type'])
                                    ->where(['type IN' => [
                                        Transaction::TYPE_LOAN,
                                        Transaction::TYPE_LOAN_REPAYMENT,
                                        Transaction::TYPE_CANCELED_CHECK,
                                    ]]);
                            },
                        ])
                        ->where(['Projects.status_id' => Project::STATUS_AWARDED_AND_DISBURSED]);
                },
            ])
            ->orderByAsc('FundingCycles.vote_end')
            ->all();

        $bars = [];
        /** @var FundingCycle $fundingCycle */
        foreach ($fundingCycles as $fundingCycle) {
            $loanTotal = 0;
            $repaymentTotal = 0;

            foreach ($fundingCycle->projects as $project) {
                foreach ($project->transactions as $transaction) {
                    $amount = $transaction->amount_net / 100; // Convert from cents to dollars
                    if ($transaction->type === Transaction::TYPE_LOAN) {
                        $loanTotal += $amount;
                    } elseif ($transaction->type === Transaction::TYPE_LOAN_REPAYMENT) {
                        $repaymentTotal += $amount;
                    } elseif ($transaction->type === Transaction::TYPE_CANCELED_CHECK) {
                        // Canceled checks are treated as negative loans,
                        // since they represent money that was expected to be paid out but wasn't
                        $loanTotal -= $amount;
                    }
                }
            }

            if (!$loanTotal) {
                continue;
            }

            $bars[] = [
                'date' => $fundingCycle->vote_end->addWeeks(1), // Since the distribution is shortly after the vote ends
                'loansOutstanding' => $loanTotal - $repaymentTotal,
                'loansRepaid' => $repaymentTotal,
            ];
        }

        return $bars;
    }

    /**
     * Returns the total amount that has been loaned out across all projects, minus any canceled checks
     *
     * @return float
     */
    public function getTotalLoanedOut(): float
    {
        $result = $this->find()
            ->where(['type' => Transaction::TYPE_LOAN])
            ->select(['total' => $this->find()->func()->sum('amount_net')])
            ->first();

        $totalLoanedOut = $result
            ? $result->total / 100 // Convert from cents to dollars
            : 0;

        $result = $this->find()
            ->where(['type' => Transaction::TYPE_CANCELED_CHECK])
            ->select(['total' => $this->find()->func()->sum('amount_net')])
            ->first();

        $totalCanceled = $result
            ? $result->total / 100 // Convert from cents to dollars
            : 0;

        return $totalLoanedOut - $totalCanceled;
    }
}
