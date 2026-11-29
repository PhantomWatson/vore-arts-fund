<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Application;
use App\Model\Entity\Report;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;

/**
 * App\Model\Entity\Report Test Case
 *
 * @uses \App\Model\Entity\Report
 */
class ReportTest extends TestCase
{
    /**
     * Tests that the creation date is converted to local time
     *
     * @return void
     */
    public function testDateLocal(): void
    {
        $report = new Report(['created' => new DateTime('2025-01-15 02:00:00', 'UTC')]);

        $this->assertSame(Application::LOCAL_TIMEZONE, $report->date_local->getTimezone()->getName());
        $this->assertSame('2025-01-14 21:00:00', $report->date_local->format('Y-m-d H:i:s'));

        // Not covered: a missing `created` value causes an error, despite the nullable return type
    }
}
