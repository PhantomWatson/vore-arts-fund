<?php
/**
 * @var \App\Model\Entity\Project $project
 * @var \App\Model\Entity\FundingCycle $fundingCycle
 * @var array<\App\Model\Entity\Question> $questions
 * @var \App\Model\Entity\User $user
 * @var \App\View\AppView $this
 * @var string $deadline
 * @var string $fromNow
 * @var array<string> $categories
 * @var array<\App\Model\Entity\Project> $hasPastProjects
 * @var mixed $key
 */

use App\Model\Entity\Project;
use App\Model\Entity\ProjectImage;

$formId = 'project-form';
$defaultFormTemplate = include CONFIG . 'bootstrap_form.php';
$data = $this->getRequest()->getData();
$saveMode = $data['save-mode'] ?? null;

// After a failed submission, re-populate with the submitted images rather than the saved ones
/** @var list<array{
 *     caption: string,
 *     filename: string,
 *     id: int|null,
 *     weight: int|null
 * }> $preloadImageData
 */
$preloadImageData = array_map(function (ProjectImage|array $image) {
    return [
        'caption' => $image['caption'] ?? '',
        'filename' => $image['filename'] ?? null,
        'id' => $image['id'] ?? null,
        'weight' => $image['weight'] ?? null,
    ];
}, $data['images'] ?? $project->images ?? []);

$getAgreementCheckedValue = function ($key, $data, $project)
{
    if (isset($data[$key])) {
        return $data[$key] ? 'checked="checked"' : '';
    }

    return $project->isNew() ? '' : 'checked="checked"';
};
?>

<div class="apply row">
    <?php if ($project->isNew() && $hasPastProjects && $this->getRequest()->is('get')) : ?>
        <div class="col">
            <fieldset>
                <?php if ($this->getRequest()->getQuery('reapply')) : ?>
                    <legend>
                        Resubmitting
                    </legend>
                    <p>
                        You are resubmitting a past application. Please review the information below and make any
                        changes to ensure that it is up to date before submitting.
                    </p>
                    <p>
                        If you'd like to change which application you're resubmitting, you can
                        <?= $this->Html->link(
                            'select a different project',
                            [
                                'prefix' => false,
                                'controller' => 'Projects',
                                'action' => 'reapply',
                            ],
                        ) ?>.
                    </p>
                <?php else : ?>
                    <legend>
                        Resubmit a past application?
                    </legend>
                    <p>
                        If you've previously applied for funding for this project, you can save time and
                        <?= $this->Html->link(
                            'resubmit a past application',
                            [
                                'prefix' => false,
                                'controller' => 'Projects',
                                'action' => 'reapply',
                            ],
                        ) ?>.
                    </p>
                <?php endif; ?>
            </fieldset>
        </div>
    <?php endif; ?>

    <div class="col">
        <fieldset>
            <legend>
                Deadline
            </legend>
            <?php if ($project->status_id == Project::STATUS_REVISION_REQUESTED) : ?>
                <p>
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <strong>We'll need this project to be revised before we can accept it.</strong>
                    For details,
                    <?= $this->Html->link(
                        'check this project\'s messages',
                        [
                            'prefix' => 'My',
                            'controller' => 'Projects',
                            'action' => 'messages',
                            'id' => $project->id,
                        ],
                    ) ?>
                </p>
                <p>
                    The deadline for finalizing your application is
                    <?= $fundingCycle->resubmit_deadline_local->format('F j, Y') ?>, after which you won't be able to
                    update it. If it hasn't been revised and accepted by that date, then it won't be eligible for funding in
                    this funding cycle.
                </p>
            <?php else : ?>
                <p>
                    The deadline to submit an application in the current funding cycle is
                    <strong><?= $deadline ?></strong> (<?= $fromNow ?>).
                    For more information about future opportunities for funding, refer to the
                    <?= $this->Html->link(
                        'Funding Cycles',
                        [
                            'prefix' => false,
                            'controller' => 'FundingCycles',
                            'action' => 'index',
                        ],
                    ) ?> page.
                </p>
            <?php endif; ?>
        </fieldset>
    </div>
</div>

<div class="apply">
    <?= $this->Form->create($project, ['enctype' => 'multipart/form-data', 'id' => $formId]) ?>
    <fieldset>
        <legend>
            Applicant Eligibility
        </legend>
        <p>
            To apply for funding, you must attest that the applicant
        </p>
        <?= $this->element('eligibility_applicant') ?>
        <div class="form-check required">
            <input type="hidden" name="eligibility-applicant-agree" value="0" />
            <input class="form-check-input" type="checkbox" value="1" id="eligibility-applicant-agree-checkbox"
                   required="required" name="eligibility-applicant-agree"
                   <?= $getAgreementCheckedValue('eligibility-applicant-agree', $data, $project) ?>
            >
            <label class="form-check-label" for="eligibility-applicant-agree-checkbox">
                I am eligible to apply
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>
            Project Eligibility
        </legend>
        <p>
            To apply for funding, you must attest that the project for which funding is requested
        </p>
        <?= $this->element('eligibility_project') ?>
        <div class="form-check required">
            <input type="hidden" value="0" name="eligibility-project-agree" />
            <input class="form-check-input" type="checkbox" value="1" id="eligibility-project-agree-checkbox"
                   required="required" name="eligibility-project-agree"
                   <?= $getAgreementCheckedValue('eligibility-project-agree', $data, $project) ?>
            >
            <label class="form-check-label" for="eligibility-project-agree-checkbox">
                This project qualifies for funding
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>
            Application Terms
        </legend>
        <ol>
            <li>
                Reports about the status of this project must be submitted to the Vore Arts Fund at least annually and
                upon its completion. A form is provided on this website for submitting these reports, and loan
                recipients will be emailed reminders when reports are due.
            </li>
            <li>
                By applying for a loan, you grant the Vore Arts Fund the right to publicly release the provided
                information and media (excluding mailing address) to the public, which it may do for purposes such
                as transparency and promotion.
            </li>
            <li>
                The Vore Arts Fund does not claim project ownership nor a business relationship with the applicant.
                Applicants and loan recipients retain all ownership of and copyright to their intellectual property.
            </li>
            <li>
                Neither the acceptance of an application nor the funding of a project by the Vore Arts Fund constitutes support or endorsement of the views,
                opinions, or claims of applicants and loan recipients.
            </li>
        </ol>
        <div class="form-check required">
            <input type="hidden" value="0" name="loan-terms-agree" />
            <input class="form-check-input" type="checkbox" value="1" id="loan-terms-agree-checkbox" required="required"
                   name="loan-terms-agree"
                <?= $getAgreementCheckedValue('loan-terms-agree', $data, $project) ?>
            >
            <label class="form-check-label" for="loan-terms-agree-checkbox">
                I agree to these terms
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>
            Loan Terms
        </legend>

        <p>
            You will be asked to agree to these terms and provide your tax ID number before receiving a loan (but not right now).
        </p>

        <?= $this->element('loan_terms') ?>
    </fieldset>

    <?= $this->element(
        'Projects/form/funding_request',
        compact('fundingCycle', 'defaultFormTemplate')
    ) ?>

    <?= $this->element(
        'Projects/form/project',
        compact('questions')
    ) ?>

    <?= $this->element(
        'Projects/form/images',
        compact('preloadImageData', 'defaultFormTemplate')
    ) ?>

    <?= $this->element(
        'Projects/form/mailing_address',
        compact('project', 'defaultFormTemplate')
    ) ?>

    <div class="form-group save-mode">
        <div class="form-check">
            <input class="form-check-input" type="radio" name="save-mode" id="save-draft" value="save"
                <?= $saveMode != 'submit' ? 'checked' : null ?>>
            <label class="form-check-label" for="save-draft">
                <span class="icon"><i class="fa-solid fa-floppy-disk"></i></span>
                Save as draft without submitting
            </label>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="radio" name="save-mode" value="submit" id="save-submit"
                <?= $saveMode == 'submit' ? 'checked' : null ?>>
            <label class="form-check-label" for="save-submit">
                <span class="icon"><i class="fa-solid fa-paper-plane"></i></span>
                Submit to review committee
            </label>
        </div>
    </div>

    <?= $this->Form->button(
        'Submit',
        [
            'type' => 'submit',
            'class' => 'btn btn-primary',
        ],
    ) ?>
    <?= $this->Form->end() ?>
</div>

<?= $this->element('load_app_files') ?>
<?= $this->element('expired_session_handler', compact('formId')) ?>

<script>
    const amountRequested = document.querySelector('input[name=amount_requested]');
    amountRequested.addEventListener('change', (event) => {
        const input = event.target;
        const max = parseInt(input.max);
        if (input.value > max) {
            input.value = max;
            document.getElementById('maximum-allowed-request').style.fontWeight = 'bold';
        }
    });

    const toggleSaveModeOptionHighlight = () => {
        document.querySelectorAll('input[name="save-mode"]').forEach(radioBtn => {
            // Embolden checked option
            radioBtn.parentElement.querySelector('label').style.fontWeight = radioBtn.checked ? 'bold' : 'normal';

            if (!radioBtn.checked) {
                return;
            }

            // Update submit button text
            const submitBtn = document.getElementById(<?= json_encode($formId) ?>)
                .querySelector('button[type="submit"]');
            submitBtn.innerHTML = radioBtn.value[0].toUpperCase() + radioBtn.value.slice(1);
        });
    }
    document.querySelectorAll('input[name="save-mode"]').forEach(button => {
        button.addEventListener('change', toggleSaveModeOptionHighlight);
    });
    document.addEventListener('DOMContentLoaded', () => {
        toggleSaveModeOptionHighlight();

        // Workaround for this not working automatically without the delay when navigating back
        setTimeout(() => {
            toggleSaveModeOptionHighlight();
        }, 1000);
    });
</script>
