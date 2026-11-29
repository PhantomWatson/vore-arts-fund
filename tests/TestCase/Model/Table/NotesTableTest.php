<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\Note;
use App\Model\Table\NotesTable;
use Cake\Event\EventList;
use Cake\Event\EventManager;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\NotesTable Test Case
 *
 * @uses \App\Model\Table\NotesTable
 */
class NotesTableTest extends TestCase
{
    use InsertRowTrait;
    use ValidationAssertionsTrait;

    protected array $fixtures = [
        'app.Categories',
        'app.FundingCycles',
        'app.Notes',
        'app.Projects',
        'app.Users',
    ];

    private NotesTable $Notes;

    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        /** @var \App\Model\Table\NotesTable $table */
        $table = $this->getTableLocator()->get('Notes');
        $this->Notes = $table;
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string>}>
     */
    public static function validationProvider(): array
    {
        return [
            'valid' => [['body' => 'A note'], []],
            'missing body' => [[], ['body']],
            'blank body' => [['body' => ''], ['body']],
            'body too long' => [['body' => str_repeat('a', 2001)], ['body']],
        ];
    }

    /**
     * @return void
     */
    #[DataProvider('validationProvider')]
    public function testValidationDefault(array $data, array $expectedFields): void
    {
        $this->assertInvalidFields($expectedFields, $this->Notes, $data);
    }

    /**
     * @return void
     */
    public function testBuildRules(): void
    {
        $note = $this->Notes->newEmptyEntity();
        $note->patch(
            ['body' => 'A note', 'project_id' => 999, 'type' => Note::TYPE_NOTE, 'user_id' => 999],
            ['guard' => false],
        );

        $this->assertFalse($this->Notes->save($note));
        $this->assertSame(['user_id', 'project_id'], array_keys($note->getErrors()));
    }

    /**
     * Tests that internal notes are hidden, while other types can be shown to applicants
     *
     * @return void
     */
    public function testFindNotInternal(): void
    {
        $expected = [];
        $types = [
            Note::TYPE_MESSAGE_TO_APPLICANT,
            Note::TYPE_MESSAGE_FROM_APPLICANT,
            Note::TYPE_REVISION_REQUEST,
            Note::TYPE_REJECTION,
        ];
        foreach ($types as $type) {
            $expected[] = $this->insertRow('Notes', [
                'body' => 'A note',
                'project_id' => 1,
                'type' => $type,
                'user_id' => 1,
            ]);
        }

        // The fixture's only note is internal
        $ids = $this->Notes->find('notInternal')->all()->extract('id')->toList();

        $this->assertEqualsCanonicalizing($expected, $ids);
    }

    /**
     * @return array<string, array{int, string|null}>
     */
    public static function afterSaveProvider(): array
    {
        return [
            'internal note' => [Note::TYPE_NOTE, null],
            'message to applicant' => [Note::TYPE_MESSAGE_TO_APPLICANT, 'Note.sentToApplicant'],
            'message from applicant' => [Note::TYPE_MESSAGE_FROM_APPLICANT, 'Note.sentByApplicant'],
            'revision request' => [Note::TYPE_REVISION_REQUEST, null],
            'rejection' => [Note::TYPE_REJECTION, null],
        ];
    }

    /**
     * Tests that events are dispatched when new messages are saved
     *
     * @return void
     */
    #[DataProvider('afterSaveProvider')]
    public function testAfterSave(int $type, ?string $expectedEvent): void
    {
        $this->loadRoutes();
        EventManager::instance()->setEventList(new EventList());

        $note = $this->Notes->newEmptyEntity();
        $note->patch(['body' => 'A message', 'project_id' => 1, 'type' => $type, 'user_id' => 1], ['guard' => false]);
        $this->Notes->saveOrFail($note);

        foreach (['Note.sentToApplicant', 'Note.sentByApplicant'] as $event) {
            if ($event === $expectedEvent) {
                $this->assertEventFired($event);
                continue;
            }
            $this->assertFalse($this->wasDispatched($event), "$event should not have been dispatched");
        }
    }

    /**
     * @param string $eventName Name of the event
     * @return bool
     */
    private function wasDispatched(string $eventName): bool
    {
        return EventManager::instance()->getEventList()->hasEvent($eventName);
    }
}
