<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\Transaction;
use Cake\Http\Exception\BadRequestException;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Entity\Transaction Test Case
 *
 * Transaction amounts are stored in cents.
 *
 * Not covered: negative amounts.
 *
 * @uses \App\Model\Entity\Transaction
 */
class TransactionTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function typeProvider(): array
    {
        return [
            'donation' => [Transaction::TYPE_DONATION, 'Donation'],
            'loan repayment' => [Transaction::TYPE_LOAN_REPAYMENT, 'Loan repayment'],
            'loan' => [Transaction::TYPE_LOAN, 'Loan'],
            'canceled check' => [Transaction::TYPE_CANCELED_CHECK, 'Canceled check'],
        ];
    }

    /**
     * Tests type names, via both the static method and the virtual property
     *
     * @return void
     */
    #[DataProvider('typeProvider')]
    public function testTypeName(int $type, string $expected): void
    {
        $this->assertSame($expected, Transaction::getTypeName($type));
        $this->assertSame($expected, (new Transaction(['type' => $type]))->type_name);
    }

    /**
     * Tests that every type is listed
     *
     * @return void
     */
    public function testGetTypes(): void
    {
        $expected = array_column(self::typeProvider(), 1, 0);

        $this->assertSame($expected, Transaction::getTypes());
    }

    /**
     * Tests that an unrecognized type is rejected
     *
     * @return void
     */
    public function testGetTypeNameWithUnrecognizedType(): void
    {
        $this->expectException(BadRequestException::class);
        Transaction::getTypeName(999);
    }

    /**
     * Tests the conversion of amounts to dollars
     *
     * @return void
     */
    public function testDollarAmounts(): void
    {
        $transaction = new Transaction(['amount_gross' => 123456, 'amount_net' => 119846]);

        $this->assertSame(1234.56, $transaction->dollar_amount_gross);
        $this->assertSame(1198.46, $transaction->dollar_amount_net);
        $this->assertSame('$1,234.56', $transaction->dollar_amount_gross_formatted);
        $this->assertSame('$1,198.46', $transaction->dollar_amount_net_formatted);
    }

    /**
     * Tests that missing amounts are treated as zero
     *
     * @return void
     */
    public function testDollarAmountsWhenNotSet(): void
    {
        $transaction = new Transaction(['amount_gross' => null, 'amount_net' => null]);

        $this->assertSame(0.0, $transaction->dollar_amount_gross);
        $this->assertSame(0.0, $transaction->dollar_amount_net);
        $this->assertSame('$0.00', $transaction->dollar_amount_net_formatted);
    }

    /**
     * Tests that the processing fee is the difference between the gross and net amounts
     *
     * @return void
     */
    public function testProcessingFee(): void
    {
        $transaction = new Transaction(['amount_gross' => 10000, 'amount_net' => 9680]);

        $this->assertSame('$3.20', $transaction->processing_fee_formatted);
        $this->assertSame(
            '$96.80 <span class="transaction-fee">(+ $3.20 processing fee)</span>',
            $transaction->dollar_amount_net_formatted_with_fee,
        );

        // Not covered: equal gross and net amounts currently produce a "$0.00" processing fee
    }

    /**
     * Tests that no processing fee is shown when the net amount isn't known yet
     *
     * @return void
     */
    public function testProcessingFeeWithoutNetAmount(): void
    {
        $transaction = new Transaction(['amount_gross' => 10000, 'amount_net' => null]);

        $this->assertSame('', $transaction->processing_fee_formatted);
        $this->assertSame('$0.00', $transaction->dollar_amount_net_formatted_with_fee);
    }

    /**
     * Tests that the date is formatted according to the local time zone
     *
     * @return void
     */
    public function testDateFormatted(): void
    {
        // This is still the previous day in local time
        $transaction = new Transaction(['date' => new DateTime('2025-03-01 02:00:00', 'UTC')]);

        $this->assertSame('February 28, 2025', $transaction->date_formatted);
    }

    /**
     * Tests that a missing date is formatted as an empty string
     *
     * @return void
     */
    public function testDateFormattedWhenNotSet(): void
    {
        $this->assertSame('', (new Transaction(['date' => null]))->date_formatted);
    }
}
