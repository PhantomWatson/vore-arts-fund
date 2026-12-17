<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $authUser
 */
$activeAction = $this->getRequest()->getParam('action');
?>

<ul class="nav nav-tabs" id="myTab" role="tablist">
    <li class="nav-item" role="presentation">
        <?= $this->Html->link(
            'Account info',
            ['action' => 'changeAccountInfo'],
            ['class' => 'nav-link' . ($activeAction == 'changeAccountInfo' ? ' active' : '')]
        ) ?>
    </li>
    <li class="nav-item" role="presentation">
        <?= $this->Html->link(
            'Update password',
            ['action' => 'updatePassword'],
            ['class' => 'nav-link' . ($activeAction == 'updatePassword' ? ' active' : '')]
        ) ?>
    </li>
    <li class="nav-item" role="presentation">
        <?= $this->Html->link(
            ($authUser->is_verified ? '' : '<i class="fa-solid fa-circle-exclamation"></i> ') . 'Verify phone number',
            ['action' => 'verify'],
            [
                'class' => 'nav-link' . ($activeAction == 'verify' ? ' active' : ''),
                'escape' => false,
            ]
        ) ?>
    </li>
</ul>
