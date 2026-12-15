<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\FundingCycle $fundingCycle
 */

$defaultFormTemplate = include CONFIG . 'bootstrap_form.php';
?>

<fieldset>
    <legend>
        Funding Request
    </legend>
    <div class="form-group required">
        <label for="amount-requested">
            Amount Requested
        </label>
        <?php $this->Form->setTemplates([
            'formGroup' => '{{input}}',
            'inputContainer' => '{{content}}',
        ]); ?>
        <div class="input-with-footnote">
            <div class="input-group">
                <span class="input-group-text">$</span>
                <?= $this->Form->control(
                    'amount_requested',
                    [
                        'required' => true,
                        'type' => 'number',
                        'step' => 1,
                        'max' => $fundingCycle->funding_available,
                        'min' => 1,
                    ],
                ) ?>
                <span class="input-group-text">.00</span>
            </div>
            <p class="footnote">
                Please round to the nearest dollar,
                <span id="maximum-allowed-request">
                        maximum <?= $fundingCycle->funding_available_formatted ?>
                    </span>
            </p>
        </div>
        <?php $this->Form->setTemplates([
            'formGroup' => $defaultFormTemplate['formGroup'],
            'inputContainer' => $defaultFormTemplate['inputContainer'],
        ]); ?>
    </div>

    <?= $this->Form->control('check_name', ['label' => 'Who should the check should be made out to?']) ?>

    <div class="input-with-footnote">
        <div class="form-group required accept-partial">
            <?= $this->Form->label('accept-partial-payout-0', 'Would you accept a partial payout?') ?>
            <?= $this->Form->radio('accept_partial_payout', [1 => 'Yes', 0 => 'No'], ['required' => true]) ?>
            <p class="footnote">
                We may not have the budget to pay out this full amount. Would you still like to be considered for a
                smaller amount?
            </p>
        </div>
    </div>
</fieldset>
