<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Application;
use App\Event\AlertListener;
use Cake\Chronos\ChronosInterface;
use Cake\Event\Event;
use Cake\Event\EventManager;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\InternalErrorException;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\ORM\Entity;
use Cake\ORM\TableRegistry;

/**
 * Project Entity
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $title
 * @property int $category_id
 * @property string|null $description
 * @property int $amount_requested In dollars
 * @property string $amount_requested_formatted e.g. $1,234
 * @property bool $accept_partial_payout
 * @property int $funding_cycle_id
 * @property string|null $check_name
 * @property int $status_id
 * @property string $status_name
 * @property float|null $voting_score
 * @property int $amount_awarded In cents
 * @property string $amount_awarded_formatted e.g. $1,234
 * @property string $amount_awarded_formatted_cents e.g. $1,234.56
 * @property mixed $status_summary
 * @property \Cake\I18n\DateTime|null $loan_agreement_date
 * @property \Cake\Chronos\ChronosInterface|\Cake\I18n\DateTime|null $loan_agreement_date_local
 * @property \Cake\I18n\DateTime|null $loan_due_date
 * @property int|null $loan_agreement_version
 * @property string|null $tin
 * @property string $address
 * @property string $zipcode
 * @property bool $requires_tin
 * @property string $loan_agreement_signature
 * @property bool $is_finalized TRUE if a final report has been submitted
 * @property bool $is_repaid TRUE if the loan has been fully repaid
 * @property \Cake\I18n\Date $loan_awarded_date The date that disbursement was recorded
 * @property string $loan_awarded_date_formatted
 * @property \Cake\I18n\DateTime[] $disbursement_dates_local
 * @property \Cake\I18n\DateTime $created
 * @property \Cake\I18n\DateTime $modified
 *
 * @property \App\Model\Entity\Answer[] $answers
 * @property \App\Model\Entity\Category $category
 * @property \App\Model\Entity\FundingCycle $funding_cycle
 * @property \App\Model\Entity\Image[] $images
 * @property \App\Model\Entity\Message[] $messages
 * @property \App\Model\Entity\Note[] $notes
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\Vote[] $votes
 * @property \App\Model\Entity\Report[] $reports
 * @property \App\Model\Entity\Transaction[] $transactions
 * @property \App\Model\Entity\Nudge[] $nudges
 */
class Project extends Entity
{
    public const STATUS_DRAFT = 0;
    public const STATUS_UNDER_REVIEW = 1;
    public const STATUS_ACCEPTED = 2;
    public const STATUS_REJECTED = 3;
    public const STATUS_REVISION_REQUESTED = 4;
    public const STATUS_AWARDED_NOT_YET_DISBURSED = 5;
    public const STATUS_AWARDED_AND_DISBURSED = 6;
    public const STATUS_NOT_AWARDED = 7;
    public const STATUS_WITHDRAWN = 8;
    public const STATUS_DELETED = 9;

    public const ICON_ACCEPTED = '<i class="fa-solid fa-thumbs-up"></i>';
    public const ICON_REJECTED = '<i class="fa-solid fa-heart-crack"></i>';
    public const ICON_REVISION_REQUESTED = '<i class="fa-solid fa-rotate-left"></i>';
    public const ICON_MESSAGE = '<i class="fa-solid fa-message"></i>';
    public const ICON_NOTE = '<i class="fa-solid fa-file-lines"></i>';
    public const ICON_FUND = '<i class="fa-solid fa-sack-dollar"></i>';
    public const ICON_UNKNOWN = '<i class="fa-solid fa-question"></i>';
    public const ICON_SAVE = '<i class="fa-solid fa-floppy-disk"></i>';
    public const ICON_SUBMIT = '<i class="fa-solid fa-share-from-square"></i>';
    public const ICON_WITHDRAW = '<i class="fa-solid fa-ban"></i>';
    public const ICON_REPORT = '<i class="fa-solid fa-file-lines"></i>';
    public const ICON_DELETE = '<i class="fa-solid fa-trash"></i>';

    /** @var int Maximum amount that can be requested (in dollars) */
    public const MAXIMUM_ALLOWED_REQUEST = 1000000; // One million dollars

    public const IRS_REPORTING_THRESHOLD = 60000; // $600 in cents

    public const VIEWABLE_STATUSES = [
        Project::STATUS_ACCEPTED,
        Project::STATUS_AWARDED_NOT_YET_DISBURSED,
        Project::STATUS_AWARDED_AND_DISBURSED,
        Project::STATUS_NOT_AWARDED,
    ];

    // When, starting from the signing of the loan agreement, the loan is automatically considered canceled
    public const DUE_DATE = '5 years';

    public const ZIPCODE_REGEX = '^\d{5}([ \-]\d{4})?$';

    /**
     * Returns TRUE if this project can be viewed by the public
     *
     * @return bool
     */
    public function isViewable(): bool
    {
        return in_array($this->status_id, self::VIEWABLE_STATUSES);
    }

    /**
     * Returns TRUE if this project can be updated by the applicant
     *
     * @return bool
     */
    public function isUpdatable(): bool
    {
        $updatableStatuses = [
            Project::STATUS_DRAFT,
            Project::STATUS_REVISION_REQUESTED,
        ];

        return in_array($this->status_id, $updatableStatuses);
    }

    /**
     * Returns TRUE if reports can be submitted for this proejct
     *
     * @return bool
     */
    public function isReportable(): bool
    {
        return $this->status_id == self::STATUS_AWARDED_AND_DISBURSED && !$this->is_finalized;
    }

    /**
     * @return array<string>
     */
    public static function getStatuses(): array
    {
        return [
            self::STATUS_DRAFT              => 'Draft',
            self::STATUS_UNDER_REVIEW       => 'Under Review',
            self::STATUS_ACCEPTED           => 'Accepted',
            self::STATUS_REJECTED           => 'Not Accepted',
            self::STATUS_REVISION_REQUESTED => 'Revision Requested',
            self::STATUS_AWARDED_NOT_YET_DISBURSED => 'Awarded (Disbursement Pending)',
            self::STATUS_AWARDED_AND_DISBURSED     => 'Awarded',
            self::STATUS_NOT_AWARDED        => 'Not Awarded',
            self::STATUS_WITHDRAWN          => 'Withdrawn',
            self::STATUS_DELETED           => 'Deleted',
        ];
    }

    /**
     * @return array<string>
     */
    public static function getStatusActions(): array
    {
        return [
            self::STATUS_DRAFT => [
                'icon' => self::ICON_SAVE,
                'label' => 'Save this application as a draft',
            ],
            self::STATUS_UNDER_REVIEW => [
                'icon' => self::ICON_SUBMIT,
                'label' => 'Submit this application for review',
            ],
            self::STATUS_ACCEPTED => [
                'icon' => self::ICON_ACCEPTED,
                'label' => 'Accept this application',
            ],
            self::STATUS_REJECTED => [
                'icon' => self::ICON_REJECTED,
                'label' => 'Reject this application',
            ],
            self::STATUS_REVISION_REQUESTED => [
                'icon' => self::ICON_REVISION_REQUESTED,
                'label' => 'Request revision',
            ],
            self::STATUS_AWARDED_NOT_YET_DISBURSED => [
                'icon' => self::ICON_FUND,
                'label' => 'Award funding to this project',
            ],
            self::STATUS_AWARDED_AND_DISBURSED => [
                'icon' => self::ICON_FUND,
                'label' => 'Mark project as having had funding disbursed',
            ],
            self::STATUS_NOT_AWARDED => [
                'icon' => self::ICON_REJECTED,
                'label' => 'Decline to award funding to this project',
            ],
            self::STATUS_WITHDRAWN => [
                'icon' => self::ICON_WITHDRAW,
                'label' => 'Withdraw this application',
            ],
            self::STATUS_DELETED => [
                'icon' => self::ICON_DELETE,
                'label' => 'Delete this application',
            ],
        ];
    }

    /**
     * @param int $statusId
     * @return array [icon, label]
     */
    public static function getStatusAction(int $statusId): array
    {
        $actions = self::getStatusActions();
        if (key_exists($statusId, $actions)) {
            return $actions[$statusId];
        }
        throw new InternalErrorException("Unrecognized status: $statusId");
    }

    /**
     * Takes a current status and returns an array of valid statuses that this project can be changed to
     *
     * @param int $currentStatusId
     * @return array<int>
     */
    public static function getValidStatusOptions(int $currentStatusId): array
    {
        switch ($currentStatusId) {
            case self::STATUS_DRAFT:
                return [
                    self::STATUS_UNDER_REVIEW,
                    self::STATUS_WITHDRAWN,
                    self::STATUS_DELETED,
                ];
            case self::STATUS_REVISION_REQUESTED:
                return [
                    self::STATUS_UNDER_REVIEW,
                    self::STATUS_WITHDRAWN,
                ];
            case self::STATUS_UNDER_REVIEW:
                return [
                    self::STATUS_ACCEPTED,
                    self::STATUS_REJECTED,
                    self::STATUS_REVISION_REQUESTED,
                    self::STATUS_WITHDRAWN,
                ];
            case self::STATUS_ACCEPTED:
                return [
                    self::STATUS_AWARDED_NOT_YET_DISBURSED,
                    self::STATUS_NOT_AWARDED,
                    self::STATUS_WITHDRAWN,
                ];
            case self::STATUS_AWARDED_NOT_YET_DISBURSED:
                return [
                    self::STATUS_AWARDED_AND_DISBURSED,
                    self::STATUS_WITHDRAWN,
                ];
            case self::STATUS_WITHDRAWN:
                return [self::STATUS_DELETED];

            // "Final" statuses
            case self::STATUS_REJECTED:
            case self::STATUS_AWARDED_AND_DISBURSED:
            case self::STATUS_NOT_AWARDED:
            case self::STATUS_DELETED:
                return [];
        }

        throw new InternalErrorException("Unrecognized status: $currentStatusId");
    }

    /**
     * Returns TRUE if this project can be transitioned to the given status
     *
     * @param int $statusId
     * @return bool
     */
    public function canTransitionTo(int $statusId): bool
    {
        $options = self::getValidStatusOptions($this->status_id);

        return in_array($statusId, $options);
    }

    /**
     * Returns the name of a status
     *
     * @param int $statusId
     * @return string
     * @throws \Cake\Http\Exception\InternalErrorException
     */
    public static function getStatus(int $statusId): string
    {
        $statuses = self::getStatuses();
        if (key_exists($statusId, $statuses)) {
            return $statuses[$statusId];
        }
        throw new InternalErrorException("Status #$statusId not recognized");
    }

    public static function getStatusesNeedingMessages(): array
    {
        return [
            self::STATUS_REVISION_REQUESTED,
            self::STATUS_REJECTED,
        ];
    }

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * Note that when '*' is set to true, this allows all unspecified fields to
     * be mass assigned. For security purposes, it is advised to set '*' to false
     * (or remove it), and explicitly make individual fields accessible as needed.
     *
     * @var array
     */
    protected array $_accessible = [
        'title' => true,
        'category_id' => true,
        'description' => true,
        'amount_requested' => true,
        'accept_partial_payout' => true,
        'category' => true,
        'answers' => true,
        'images' => false,
        'check_name' => true,
        'address' => true,
        'zipcode' => true,
        '*' => false,
    ];

    /**
     * @return string
     * @see \App\Model\Entity\Project::$status_name
     */
    protected function _getStatusName(): string
    {
        return self::getStatus($this->status_id);
    }

    /**
     * Returns the deadline to submit the current application (which may be in the "resubmit" window after the initial
     * application window)
     *
     * If application is draft, deadline is application_end
     * If application is revision-requested, deadline is resubmit_deadline
     *
     * @return \Cake\I18n\DateTime
     * @throws \Cake\Http\Exception\BadRequestException
     */
    public function getSubmitDeadline(): DateTime
    {
        switch ($this->status_id) {
            case Project::STATUS_DRAFT:
                return $this->funding_cycle->application_end;
            case Project::STATUS_REVISION_REQUESTED:
                return $this->funding_cycle->resubmit_deadline;
            default:
                throw new BadRequestException('That application cannot currently be updated.');
        }
    }

    /**
     * Returns the sum of all vote weights
     *
     * @return float|null
     * @see \App\Model\Entity\Project::$voting_score
     */
    protected function _getVotingScore(): ?float
    {
        if (!isset($this->votes) || empty($this->votes)) {
            return null;
        }

        $total = 0;
        foreach ($this->votes as $vote) {
            $total += $vote->weight;
        }

        return $total;
    }

    /**
     * @return string
     * @see \App\Model\Entity\Project::$amount_requested_formatted
     */
    protected function _getAmountRequestedFormatted(): string
    {
        return ($this->accept_partial_payout ? 'Up to ' : '') . '$' . number_format($this->amount_requested);
    }

    protected function _getStatusSummary()
    {
        $retval = '';
        $startsWithVowel = in_array(strtolower(substr($this->category->name, 0, 1)), ['a', 'e', 'i', 'o', 'u']);
        switch ($this->category->name) {
            case 'Other':
                $retval .= 'A miscellaneous';
                break;
            default:
                $retval .= ($startsWithVowel ? 'An ' : 'A ') . lcfirst($this->category->name);
        }
        $retval .= " project by {$this->user->name}, who ";
        if ($this->isAwarded()) {
            $retval .= 'was awarded ' . (
                $this->amount_awarded ? $this->amount_awarded_formatted : ' funding (amount pending)'
            );
        } else {
            $retval .= $this->funding_cycle->votingHasPassed() ? 'requested ' : 'is requesting ';
            $retval .= strtolower($this->amount_requested_formatted);
        }

        return $retval;
    }

    protected function _getAmountAwardedFormatted(): string
    {
        return '$' . number_format(($this->amount_awarded ?: 0) / 100);
    }

    protected function _getAmountAwardedFormattedCents(): string
    {
        return '$' . number_format(($this->amount_awarded ?: 0) / 100, 2);
    }

    /**
     * Returns the latest loan terms version number
     *
     * Assumes that src/LoanTerms contains files named loan_terms_1.php, loan_terms_2.php, etc.
     *
     * @return int
     */
    public static function getLatestTermsVersion(): int
    {
        $templateDir = APP . 'LoanTerms';
        $files = array_diff(scandir($templateDir), ['.', '..']);
        $files = array_filter($files, function ($file) {
            return str_contains($file, 'loan_terms_');
        });
        $versionNumbers = array_map(
            function ($file) {
                return (int)str_replace(['loan_terms_', '.php'], '', $file);
            },
            $files,
        );

        return $versionNumbers ? max($versionNumbers) : 0;
    }

    /**
     * Returns TRUE if this project has been given funding, or if we intend to fund it
     *
     * @return bool
     */
    public function isAwarded(): bool
    {
        return in_array(
            $this->status_id,
            [
                self::STATUS_AWARDED_NOT_YET_DISBURSED,
                self::STATUS_AWARDED_AND_DISBURSED,
            ],
        );
    }

    public function isDisbursed(): bool
    {
        return $this->status_id == self::STATUS_AWARDED_AND_DISBURSED;
    }

    public function dispatchSubmittedEvent(): void
    {
        $eventManager = EventManager::instance();
        $eventName = 'Project.submitted';

        // Only register the listener if it hasn't been registered yet
        if (!AlertListener::hasAlertListener($eventManager, $eventName)) {
            $eventManager->on(new AlertListener());
        }

        // Add required related resources
        if (!$this->user) {
            $this->user = TableRegistry::getTableLocator()->get('Users')->get($this->user_id);
        }

        $eventManager->dispatch(new Event(
            $eventName,
            $this,
            ['project' => $this],
        ));
    }

    public function dispatchWithdrawnEvent(): void
    {
        $eventManager = EventManager::instance();
        $eventName = 'Project.withdrawn';

        // Only register the listener if it hasn't been registered yet
        if (!AlertListener::hasAlertListener($eventManager, $eventName)) {
            $eventManager->on(new AlertListener());
        }

        $eventManager->dispatch(new Event(
            $eventName,
            $this,
            ['project' => $this],
        ));
    }

    public function dispatchMarkedDeletedEvent(): void
    {
        $eventManager = EventManager::instance();
        $eventName = 'Project.markedDeleted';

        // Only register the listener if it hasn't been registered yet
        if (!AlertListener::hasAlertListener($eventManager, $eventName)) {
            $eventManager->on(new AlertListener());
        }

        $eventManager->dispatch(new Event(
            $eventName,
            $this,
            ['project' => $this],
        ));
    }

    public function statusWasJustChangedTo($status)
    {
        $wasnt = $this->getOriginal('status_id') != $status;
        $is = $this->status_id == $status;

        return $wasnt && $is;
    }

    public function isDeleted(): bool
    {
        return $this->status_id == self::STATUS_DELETED;
    }

    /**
     * Returns TRUE if a new loan agreement can be submitted for this project
     *
     * A new loan agreement can only be signed after a project is given the "awarded" status and before an agreement
     * has already been submitted
     *
     * @return bool
     */
    public function isAgreeable(): bool
    {
        return $this->isAwarded() && $this->amount_awarded > 0 && !$this->loan_agreement_date;
    }

    /**
     * @return \Cake\Chronos\ChronosInterface|\Cake\I18n\DateTime|null
     * @see \App\Model\Entity\Project::$loan_agreement_date_local
     */
    protected function _getLoanAgreementDateLocal(): ChronosInterface|DateTime|null
    {
        return $this->loan_agreement_date
            ? $this->loan_agreement_date->setTimezone(Application::LOCAL_TIMEZONE)
            : null;
    }

    /**
     * Virtual field for ->requires_tin; returns TRUE if this project requires collection of a tax ID number
     *
     * @return bool
     * @see \App\Model\Entity\Project::$requires_tin
     */
    protected function _getRequiresTin(): bool
    {
        return $this->amount_awarded >= self::IRS_REPORTING_THRESHOLD; // $600
    }

    public function readyForReportReminder()
    {
        if ($this->isDisbursed()) {
            $reportDueDate = $this->loan_agreement_date->addMonths(6);

            return $reportDueDate->isToday();
        }

        return false;
    }

    public function hasReportDue()
    {
        if ($this->isDisbursed()) {
            $reportDueDate = $this->loan_agreement_date->addMonths(6);

            return $reportDueDate->isPast();
        }

        return false;
    }

    /**
     * Returns the current balance of the project in cents, i.e. the amount that has not yet been repaid
     *
     * @return int
     */
    public function getBalance(): int
    {
        if (!$this->amount_awarded) {
            return 0;
        }

        return $this->amount_awarded - $this->getTotalRepaid();
    }

    /**
     * Returns the total amount repaid for this project in cents
     *
     * @return int
     */
    public function getTotalRepaid(): int
    {
        if (!$this->amount_awarded) {
            return 0;
        }

        $transactions = TableRegistry::getTableLocator()
            ->get('Transactions')
            ->find()
            ->select(['amount_net'])
            ->where([
                'project_id' => $this->id,
                'type' => Transaction::TYPE_LOAN_REPAYMENT,
            ])
            ->toArray();

        return array_sum(array_map(function (Transaction $transaction) {
            return $transaction->amount_net;
        }, $transactions));
    }

    protected function _getLoanAwardedDateFormatted(): string
    {
        return $this->loan_awarded_date ? $this->loan_awarded_date->format('F j, Y') : '';
    }

    /**
     * Returns an array of disbursement dates for this project, in local time
     *
     * Only one date is expected, but it's possible that multiple disbursements have been made
     *
     * @return array<\Cake\I18n\DateTime>
     * @see \App\Model\Entity\Project::$disbursement_dates_local
     */
    protected function _getDisbursementDatesLocal(): array
    {
        $transactionsTable = TableRegistry::getTableLocator()->get('Transactions');
        $transactions = $transactionsTable->find()
            ->select(['date'])
            ->where([
                'project_id' => $this->id,
                'type' => Transaction::TYPE_LOAN,
            ])
            ->orderBy(['created' => 'DESC'])
            ->toArray();

        return array_map(function (Transaction $transaction) {
            return $transaction->date->setTimezone(Application::LOCAL_TIMEZONE);
        }, $transactions);
    }

    /**
     * Returns the current loan balance in dollars
     *
     * @return float|int
     */
    public function getLoanBalance(): float|int
    {
        if (!$this->amount_awarded) {
            return 0;
        }

        return ($this->amount_awarded - $this->getTotalRepaid()) / 100;
    }

    /**
     * Returns TRUE if this project is disqualified due to not submitting reports on time
     *
     * @return bool
     */
    public function isDisqualifiedDueToNotReporting(): bool
    {
        // Not disqualified if nothing was ever awarded
        if (!$this->isDisbursed() || !$this->loan_awarded_date) {
            return false;
        }

        // Not disqualified if not enough time has passed
        if ($this->loan_awarded_date->wasWithinLast('366 days')) {
            return false;
        }

        // Collect all dates that are relevant to determining whether the project is disqualified due to not reporting
        $reportsTable = TableRegistry::getTableLocator()->get('Reports');
        $dates = [$this->loan_awarded_date];
        $reports = $reportsTable
            ->find()
            ->select(['created', 'is_final'])
            ->where(['project_id' => $this->id])
            ->orderByAsc('created')
            ->all();
        $hasFinalReport = false;
        foreach ($reports as $report) {
            $dates[] = new Date($report->created);
            if ($report->is_final) {
                $hasFinalReport = true;
            }
        }
        if (!$hasFinalReport) {
            $dates[] = new Date();
        }

        foreach ($dates as $key => $date) {
            if (!isset($dates[$key + 1])) {
                break;
            }

            // Is disqualified if more than a year passed
            // - before the first report
            // - between two reports
            // - or since the last, non-final report
            // (once a final report is submitted, it doesn't matter how long ago that was)
            if ($date->diffInDays($dates[$key + 1]) > 366) {
                return true;
            }
        }

        return false;
    }
}
