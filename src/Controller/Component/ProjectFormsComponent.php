<?php
declare(strict_types=1);

namespace App\Controller\Component;
use App\Controller\AppController;
use App\Model\Entity\Project;
use App\Model\Entity\ProjectImage;
use Cake\Controller\Component;
use Cake\Log\Log;

/**
 * A component for methods used by multiple controllers for handling project forms
 */
class ProjectFormsComponent extends Component
{
    /**
     * Sets view variables needed by the application form
     *
     * @return void
     */
    public function setProjectVars(): void
    {
        $controller = $this->getController();

        /** @var \App\Model\Entity\FundingCycle $fundingCycle */
        $fundingCycle = $controller->fetchTable('FundingCycles')->find('currentApplying')->first();
        $categories = $controller->fetchtable('Categories')->getOrdered();
        $deadline = $fundingCycle?->application_end_local->format('F j, Y');
        $questionsTable = $controller->fetchTable('Questions');
        $questions = $questionsTable->find('forProject')->toArray();
        $controller->set(compact('categories', 'fundingCycle', 'deadline', 'questions'));
    }

    /**
     * @param array $data Request data
     * @param \App\Model\Entity\Project $project
     * @param int $userId
     * @return void
     */
    public function processImages(array $data, Project $project, int $userId): void
    {
        /** @var AppController $controller */
        $controller = $this->getController();

        $projectImagesTable = $controller->fetchTable('ProjectImages');

        foreach ($data['images'] ?? [] as $key => $data) {
            $weight = $key + 1;
            $filename = $data['filename'] ?? null;
            $caption = $data['caption'] ?? '';

            // Find or create image
            /** @var ProjectImage|null $image */
            $image = $projectImagesTable->getByFilename($filename);
            if ($image) {
                // Validate to prevent the user from manipulating someone else's image
                if ($image->project_id != $project->id) {
                    Log::error(
                        'User ' . $userId . ' attempted to update image ' . $filename
                        . ' for project ' . $project->id . ', but that image belongs to project '
                        . $image->project_id,
                    );
                    $controller->Flash->error(
                        "The image $filename is not associated with project $project->id"
                        . $controller->errorTryAgainContactMsg,
                        ['escape' => false],
                    );
                    continue;
                }
            } else {
                /** @var \App\Model\Entity\ProjectImage $image */
                $image = $projectImagesTable->newEmptyEntity();
                $image->project_id = $project->id;
                $image->filename = $filename;
            }

            // Set new weight and caption
            $image->weight = $weight;
            $image->caption = $caption;
            if (!$projectImagesTable->save($image)) {
                Log::error(
                    'Error saving image for project ' . $project->id . ': ' . json_encode($image->getErrors()),
                );
                $controller->Flash->error(
                    'There was an error saving an image. Details: Record could not be added to database. '
                    . $controller->errorTryAgainContactMsg,
                    ['escape' => false],
                );
            }
        }
    }
}
