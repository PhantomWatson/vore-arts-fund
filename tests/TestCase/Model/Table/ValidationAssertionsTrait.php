<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use Cake\ORM\Table;

trait ValidationAssertionsTrait
{
    /**
     * Asserts which fields fail the table's default validation when creating a record
     *
     * @param array<string> $expectedFields Fields expected to have errors
     * @param \Cake\ORM\Table $table Table being tested
     * @param array<string, mixed> $data Data being validated
     * @return void
     */
    protected function assertInvalidFields(array $expectedFields, Table $table, array $data): void
    {
        $actual = array_keys($table->getValidator()->validate($data));
        sort($actual);
        sort($expectedFields);

        $this->assertSame($expectedFields, $actual);
    }
}
