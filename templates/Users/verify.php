<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $authUser
 */
?>

<?= $this->element('Users/account_nav') ?>

<?php if ($authUser->is_verified): ?>
    <p class="alert alert-success verification__already-verified">
        Your phone number has already been verified
    </p>
<?php elseif ($authUser->has_active_verification_code): ?>
    <?= $this->Form->create(null, ['id' => 'account-info-form']) ?>
    <fieldset>
        <?= $this->Form->control(
            'code',
            [
                'label' => 'Please enter the verification code that was sent to your phone',
                'type' => 'number',
            ],
        ) ?>
        <button type="submit" class="btn btn-primary">
            Verify
        </button>
    </fieldset>
    <?= $this->Form->end() ?>

    <p>
        Didn't receive a code?

        <?= $this->Form->postLink(
            'Resend phone number verification code',
            ['action' => 'verifyResend'],
            ['class' => 'btn btn-secondary']
        ) ?>
    </p>

    <script>
        preventMultipleSubmit('#account-info-form');
    </script>
<?php else: ?>
    <div id="account-info-form">
        <fieldset>
            <?= $this->Form->postLink(
                'Send phone number verification code',
                ['action' => 'verifyResend'],
                ['class' => 'btn btn-primary']
            ) ?>
        </fieldset>
    </div>
<?php endif; ?>
