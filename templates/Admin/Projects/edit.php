<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Project $project
 * @var \App\Model\Entity\FundingCycle $fundingCycle
 * @var \App\Model\Entity\Question[] $questions
 */
$formId = 'admin-edit-project-form';
?>

<p class="alert alert-warning">
    <i class="fa-solid fa-triangle-exclamation"></i>
    Only make updates with the consent of the applicant or for uncontroversial corrections, such as fixing typos.
</p>

<div class="apply">
    <?= $this->Form->create($project, ['enctype' => 'multipart/form-data', 'id' => $formId]) ?>

    <?= $this->element('Projects/form/funding_request', compact('fundingCycle')) ?>
    <?= $this->element('Projects/form/project', compact('questions')) ?>
    <?= $this->element('Projects/form/images', compact('project')) ?>
    <?= $this->element('Projects/form/mailing_address', compact('project')) ?>

    <?= $this->Form->button(
        'Update',
        [
            'type' => 'submit',
            'class' => 'btn btn-primary',
        ],
    ) ?>
    <?= $this->Form->end() ?>
</div>

<?= $this->element('load_app_files') ?>
