<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Project $project
 */

$defaultFormTemplate = include CONFIG . 'bootstrap_form.php';
?>

<fieldset>
    <legend>
        Mailing address
    </legend>
    <p>
        <?php if ($project->address && $project->zipcode) : ?>
            Please confirm that your mailing address is still correct, and update it if needed.
            Note that this must be a Muncie address.
        <?php else : ?>
            Before you apply for funding, we need to know your mailing address so we'll know where to send your
            check. Note that this must be a Muncie address.
        <?php endif; ?>
    </p>

    <div class="form-group required">
        <label for="amount-requested">
            Street address
        </label>
        <?php
            $wrapperStart = '<div class="input-group mb-3">';
            $wrapperEnd = '</div>';
            $postfix = '<span class="input-group-text" id="address-postfix">, Muncie, IN</span>';
            $this->Form->setTemplates([
                'formGroup' => '{{input}}',
                'inputContainer' => "$wrapperStart{{content}}$postfix$wrapperEnd",
                'inputContainerError' => "$wrapperStart{{content}}$postfix$wrapperEnd{{error}}",
            ]);
        ?>

        <?= $this->Form->control(
            'address',
            [
                'placeholder' => '123 N. Example Blvd.',
                'required' => true,
            ],
        ) ?>

        <?php $this->Form->setTemplates([
            'formGroup' => $defaultFormTemplate['formGroup'],
            'inputContainer' => $defaultFormTemplate['inputContainer'],
        ]); ?>
    </div>
    <?= $this->Form->control('zipcode', ['label' => 'ZIP code']) ?>
</fieldset>
