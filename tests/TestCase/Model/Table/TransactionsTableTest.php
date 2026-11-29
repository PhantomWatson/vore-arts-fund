<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\Project;
use App\Model\Entity\Transaction;
use App\Model\Table\TransactionsTable;
use Cake\Http\Exception\NotFoundException;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\Charge;

/**
 * App\Model\Table\TransactionsTable Test Case
 *
 * No test may contact Stripe, so every fake charge includes an expanded balance transaction. Without one, the net
 * amount is fetched from Stripe\x27s API.
 *
 * Not covered:
 * - Fetching net amounts from Stripe (when the balance transaction is missing or is only an ID) and related failures.
 *   This would require the Stripe client to be injectable.
 * - The wording of alerts, which aren\x27t sent during tests.
 *
 * @uses \App\Model\Table\TransactionsTable
 */
class TransactionsTableTest extends TestCase
{
    use InsertRowTrait;
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Categories',
        'app.FundingCycles',
        'app.Projects',
        'app.Transactions',
        'app.Users',
    ];

    private TransactionsTable $Transactions;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\TransactionsTable $table */
        $table = $this->getTableLocator()->get('Transactions');
        $this->Transactions = $table;
        $this->loadRoutes();
    }

    private const array VALID_DATA = [
        'amount_gross' => 1000,
        'amount_net' => 970,
        'date' => '2025-01-15 12:00:00',
        'type' => Transaction::TYPE_DONATION,
    ];

    /**
     * @param array<string, mixed> $metadata Charge metadata
     * @param string $id Charge ID
     * @return \Stripe\Charge
     */
    private function getCharge(array $metadata, string $id = 'ch_test'): Charge
    {
        return Charge::constructFrom([
            'amount_captured' => 1000,
            'balance_transaction' => ['id' => 'txn_test', 'net' => 941, 'object' => 'balance_transaction'],
            'id' => $id,
            'metadata' => $metadata,
            'object' => 'charge',
        ]);
    }

    /**
     * Saves a transaction in the same way the application does, including callbacks
     *
     * @param array<string, mixed> $data Values to change from self::VALID_DATA
     * @return \App\Model\Entity\Transaction
     */
    private function saveTransaction(array $data): Transaction
    {
        return $this->Transactions->saveOrFail($this->Transactions->newEntity($data + self::VALID_DATA));
    }

    /**
     * @param int $type Transaction type
     * @param int $amount Net amount in cents
     * @param int $projectId Project ID
     * @param string $date Transaction date
     * @return int
     */
    private function insertTransaction(int $type, int $amount, int $projectId = 1, string $date = 'now'): int
    {
        return $this->insertRow('Transactions', [
            'amount_gross' => $amount,
            'amount_net' => $amount,
            'date' => new DateTime($date),
            'project_id' => $projectId,
            'type' => $type,
        ]);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [[], []],
            'no project' => [['project_id' => ''], []],
            'unknown type' => [['type' => 99], ['type']],
            'non-numeric amounts' => [['amount_gross' => 'a', 'amount_net' => 'b'], ['amount_gross', 'amount_net']],
            'invalid date' => [['date' => 'someday'], ['date']],
            'name too long' => [['name' => str_repeat('a', 101)], ['name']],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $overrides, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Transactions, $overrides + self::VALID_DATA);
    }

    /**
     * @return void
     */
    public function testBuildRulesRequiresExistingProject(): void
    {
        $transaction = $this->Transactions->newEntity(['project_id' => 999] + self::VALID_DATA);

        $this->assertFalse($this->Transactions->save($transaction));
        $this->assertSame(['project_id'], array_keys($transaction->getErrors()));
    }

    /**
     * Tests that each Stripe event and charge can only be recorded once
     *
     * @return void
     */
    public function testBuildRulesPreventsDuplicateStripeRecords(): void
    {
        $ids = ['stripe_charge_id' => 'ch_test', 'stripe_event_id' => 'evt_test'];
        $this->insertRow('Transactions', $ids + ['date' => new DateTime(), 'type' => Transaction::TYPE_DONATION]);
        $duplicate = $this->Transactions->newEntity(self::VALID_DATA);
        $duplicate->patch($ids, ['guard' => false]);

        $this->assertFalse($this->Transactions->save($duplicate));
        $this->assertSame(['stripe_event_id', 'stripe_charge_id'], array_keys($duplicate->getErrors()));
    }

    /**
     * @return void
     */
    public function testAddPayment(): void
    {
        $charge = $this->getCharge([
            'name' => 'Donor Name',
            'projectId' => '1',
            'transactionType' => (string)Transaction::TYPE_LOAN_REPAYMENT,
            'userId' => '2',
        ]);

        $id = $this->Transactions->addPayment($charge, 'evt_test')->id;
        $transaction = $this->Transactions->get($id);

        $this->assertSame(1000, (int)$transaction->amount_gross);
        $this->assertSame(941, (int)$transaction->amount_net);
        $this->assertTrue((bool)$transaction->finalized);
        $this->assertSame('Donor Name', $transaction->name);
        $this->assertSame(1, $transaction->project_id);
        $this->assertSame(2, $transaction->user_id);
        $this->assertSame(Transaction::TYPE_LOAN_REPAYMENT, $transaction->type);
        $this->assertSame('ch_test', $transaction->stripe_charge_id);
        $this->assertSame('evt_test', $transaction->stripe_event_id);
        $this->assertSame('ch_test', json_decode($transaction->meta, true)['id']);
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function invalidChargeTypeProvider(): array
    {
        return [
            'missing' => [[]],
            'unrecognized' => [['transactionType' => '99']],
            'type that can\'t be paid through Stripe' => [['transactionType' => (string)Transaction::TYPE_LOAN]],
        ];
    }

    /**
     * Tests that charges without a usable type are recorded as donations
     *
     * @return void
     */
    #[DataProvider('invalidChargeTypeProvider')]
    public function testAddPaymentDefaultsToDonation(array $metadata): void
    {
        $transaction = $this->Transactions->addPayment($this->getCharge($metadata));

        $this->assertSame(Transaction::TYPE_DONATION, $transaction->type);
        $this->assertNull($transaction->project_id);
        $this->assertNull($transaction->user_id);
    }

    /**
     * @return void
     */
    public function testAddPaymentRejectsDuplicateCharge(): void
    {
        $this->Transactions->addPayment($this->getCharge([]));

        $this->assertFalse($this->Transactions->addPayment($this->getCharge([])));
    }

    /**
     * @return array<string, array{bool, int}>
     */
    public static function netAmountUpdateProvider(): array
    {
        // Whether the net amount was already finalized, expected net amount afterward
        return [
            'awaiting net amount' => [false, 941],
            'already finalized' => [true, 1000],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('netAmountUpdateProvider')]
    public function testUpdateNetAmountFromCharge(bool $finalized, int $expected): void
    {
        $id = $this->insertRow('Transactions', [
            'amount_gross' => 1000,
            'amount_net' => 1000,
            'date' => new DateTime(),
            'finalized' => $finalized,
            'stripe_charge_id' => 'ch_test',
            'type' => Transaction::TYPE_DONATION,
        ]);

        $this->assertTrue($this->Transactions->updateNetAmountFromCharge($this->getCharge([])));

        $transaction = $this->Transactions->get($id);
        $this->assertSame($expected, (int)$transaction->amount_net);
        $this->assertTrue((bool)$transaction->finalized);
    }

    /**
     * Tests that unknown charges cause a "not found" response, so that Stripe will retry later
     *
     * @return void
     */
    public function testUpdateNetAmountFromUnknownCharge(): void
    {
        $this->expectException(NotFoundException::class);
        $this->Transactions->updateNetAmountFromCharge($this->getCharge([], 'ch_unknown'));
    }

    /**
     * @return void
     */
    public function testGetNetAmountFromCharge(): void
    {
        $this->assertSame(941, TransactionsTable::getNetAmountFromCharge($this->getCharge([])));
    }

    /**
     * @return void
     */
    public function testFindForProject(): void
    {
        $this->getTableLocator()->get('Transactions')->deleteAll([]);
        $second = $this->insertRow('Transactions', [
            'created' => new DateTime('-1 day'),
            'date' => new DateTime(),
            'project_id' => 1,
            'type' => Transaction::TYPE_DONATION,
        ]);
        $first = $this->insertRow('Transactions', [
            'created' => new DateTime('-2 days'),
            'date' => new DateTime(),
            'project_id' => 1,
            'type' => Transaction::TYPE_DONATION,
        ]);
        $this->insertTransaction(Transaction::TYPE_DONATION, 100, $this->insertProject());

        $ids = $this->Transactions->find('forProject', project_id: 1)->all()->extract('id')->toList();

        $this->assertSame([$first, $second], $ids);
    }

    /**
     * Tests that disbursing a loan records the date and updates the project's status
     *
     * @return void
     */
    public function testAfterSaveWithLoan(): void
    {
        $projectsTable = $this->getTableLocator()->get('Projects');
        $projectsTable->updateAll(
            ['amount_awarded' => 10000, 'status_id' => Project::STATUS_AWARDED_NOT_YET_DISBURSED],
            ['id' => 1],
        );

        $this->saveTransaction(['project_id' => 1, 'type' => Transaction::TYPE_LOAN]);

        $project = $projectsTable->get(1);
        $this->assertSame('2025-01-15', $project->loan_awarded_date->format('Y-m-d'));
        $this->assertSame(Project::STATUS_AWARDED_AND_DISBURSED, $project->status_id);
    }

    /**
     * @return array<string, array{int, bool}>
     */
    public static function repaymentProvider(): array
    {
        // Amount of a repayment toward a $100 loan, whether it should be considered repaid
        return [
            'partial repayment' => [9999, false],
            'full repayment' => [10000, true],
            'overpayment' => [11000, true],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('repaymentProvider')]
    public function testAfterSaveWithRepayment(int $amount, bool $expected): void
    {
        $projectsTable = $this->getTableLocator()->get('Projects');
        $projectsTable->updateAll(
            ['amount_awarded' => 10000, 'status_id' => Project::STATUS_AWARDED_AND_DISBURSED],
            ['id' => 1],
        );

        $this->saveTransaction([
            'amount_gross' => $amount,
            'amount_net' => $amount,
            'project_id' => 1,
            'type' => Transaction::TYPE_LOAN_REPAYMENT,
        ]);

        $this->assertSame($expected, $projectsTable->get(1)->is_repaid);
    }

    /**
     * Tests that only this project's repayments are returned, most recent first
     *
     * @return void
     */
    public function testGetRepaymentsForProject(): void
    {
        $older = $this->insertTransaction(Transaction::TYPE_LOAN_REPAYMENT, 100, date: '-2 days');
        $newer = $this->insertTransaction(Transaction::TYPE_LOAN_REPAYMENT, 100, date: '-1 day');
        $this->insertTransaction(Transaction::TYPE_LOAN, 100);
        $this->insertTransaction(Transaction::TYPE_LOAN_REPAYMENT, 100, $this->insertProject());

        $ids = $this->Transactions->getRepaymentsForProject(1)->extract('id')->toList();

        $this->assertSame([$newer, $older], $ids);
    }

    /**
     * Tests the loan history totals, in dollars, for each finalized funding cycle that had loans
     *
     * @return void
     */
    public function testGetLoanHistory(): void
    {
        $this->getTableLocator()->get('FundingCycles')->updateAll(['is_finalized' => true], ['id' => 1]);
        $disbursed = ['status_id' => Project::STATUS_AWARDED_AND_DISBURSED];
        $projectId = $this->insertProject($disbursed);
        $this->insertTransaction(Transaction::TYPE_LOAN, 100000, $projectId);
        $this->insertTransaction(Transaction::TYPE_LOAN_REPAYMENT, 25000, $projectId);
        $this->insertTransaction(Transaction::TYPE_CANCELED_CHECK, 10000, $projectId);
        $this->insertTransaction(Transaction::TYPE_DONATION, 5000, $projectId);

        // Ignored: a project without a disbursed loan, a cycle that isn't finalized, and a cycle without loans
        $this->insertTransaction(Transaction::TYPE_LOAN, 5000, $this->insertProject());
        $unfinalized = $this->insertCycle(['-40 days', '-30 days', '-20 days', '-10 days']);
        $this->insertTransaction(
            Transaction::TYPE_LOAN,
            5000,
            $this->insertProject($disbursed + ['funding_cycle_id' => $unfinalized]),
        );
        $withoutLoans = $this->insertCycle(['-40 days', '-30 days', '-20 days', '-10 days']);
        $this->getTableLocator()->get('FundingCycles')->updateAll(['is_finalized' => true], ['id' => $withoutLoans]);

        $history = $this->Transactions->getLoanHistory();

        $this->assertCount(1, $history);
        // One week after the end of voting
        $this->assertSame('2020-06-06', $history[0]['date']->format('Y-m-d'));
        $this->assertEquals(650, $history[0]['loansOutstanding']);
        $this->assertEquals(250, $history[0]['loansRepaid']);
    }

    /**
     * Tests that the total is in dollars and that canceled checks are subtracted
     *
     * @return void
     */
    public function testGetTotalLoanedOut(): void
    {
        $this->insertTransaction(Transaction::TYPE_LOAN, 100050);
        $this->insertTransaction(Transaction::TYPE_LOAN, 20000);
        $this->insertTransaction(Transaction::TYPE_CANCELED_CHECK, 10000);
        $this->insertTransaction(Transaction::TYPE_LOAN_REPAYMENT, 5000);

        $this->assertSame(1100.5, $this->Transactions->getTotalLoanedOut());
    }

    /**
     * @return void
     */
    public function testGetTotalLoanedOutWithoutLoans(): void
    {
        $this->assertSame(0.0, $this->Transactions->getTotalLoanedOut());
    }
}
