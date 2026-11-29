<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\Note;
use App\Model\Entity\Project;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Entity\Note Test Case
 *
 * @uses \App\Model\Entity\Note
 */
class NoteTest extends TestCase
{
    /**
     * @return array<string, array{int, bool}>
     */
    public static function triggersEmailProvider(): array
    {
        return [
            'internal note' => [Note::TYPE_NOTE, false],
            'message to applicant' => [Note::TYPE_MESSAGE_TO_APPLICANT, true],
            'message from applicant' => [Note::TYPE_MESSAGE_FROM_APPLICANT, false],
            'revision request' => [Note::TYPE_REVISION_REQUEST, true],
            'rejection' => [Note::TYPE_REJECTION, true],
        ];
    }

    /**
     * Tests which types of notes cause an email to be sent
     *
     * @return void
     */
    #[DataProvider('triggersEmailProvider')]
    public function testTriggersEmail(int $type, bool $expected): void
    {
        $this->assertSame($expected, (new Note(['type' => $type]))->triggersEmail());
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function publicNameProvider(): array
    {
        // Type, name shown to applicants, name shown to admins
        return [
            'internal note' => [Note::TYPE_NOTE, 'Internal note', 'Internal note'],
            'message to applicant' => [
                Note::TYPE_MESSAGE_TO_APPLICANT,
                'Message from the review committee',
                'Message to applicant',
            ],
            'message from applicant' => [
                Note::TYPE_MESSAGE_FROM_APPLICANT,
                'Message to the review committee',
                'Message from the applicant',
            ],
            'revision request' => [Note::TYPE_REVISION_REQUEST, 'Revision request', 'Revision request'],
            'rejection' => [
                Note::TYPE_REJECTION,
                'Your project could not be accepted',
                'Your project could not be accepted',
            ],
            'unknown' => [999, 'Note (type unknown)', 'Note (type unknown)'],
        ];
    }

    /**
     * Tests the names of note types, which depend on who's viewing them
     *
     * @return void
     */
    #[DataProvider('publicNameProvider')]
    public function testGetNoteTypePublicName(int $type, string $applicantName, string $adminName): void
    {
        $this->assertSame($applicantName, Note::getNoteTypePublicName($type));
        $this->assertSame($adminName, Note::getNoteTypePublicName($type, true));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function iconProvider(): array
    {
        return [
            'internal note' => [Note::TYPE_NOTE, Project::ICON_NOTE],
            'message to applicant' => [Note::TYPE_MESSAGE_TO_APPLICANT, Project::ICON_MESSAGE],
            'message from applicant' => [Note::TYPE_MESSAGE_FROM_APPLICANT, Project::ICON_MESSAGE],
            'revision request' => [Note::TYPE_REVISION_REQUEST, Project::ICON_REVISION_REQUESTED],
            'rejection' => [Note::TYPE_REJECTION, Project::ICON_REJECTED],
            'unknown' => [999, Project::ICON_UNKNOWN],
        ];
    }

    /**
     * Tests the icon for each note type
     *
     * @return void
     */
    #[DataProvider('iconProvider')]
    public function testGetNoteTypeIcon(int $type, string $expected): void
    {
        $this->assertSame($expected, Note::getNoteTypeIcon($type));
    }

    /**
     * Tests the combined icon and (applicant-facing) name
     *
     * @return void
     */
    public function testTypeWithIcon(): void
    {
        $note = new Note(['type' => Note::TYPE_REVISION_REQUEST]);

        $this->assertSame(Project::ICON_REVISION_REQUESTED . ' Revision request', $note->type_with_icon);
    }
}
