<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Question[] $questions
 */
?>

<fieldset>
    <legend>
        Project
    </legend>
    <?= $this->Form->control('title', [
        'required' => true,
        'label' => 'The title of your project',
        'templateVars' => [
            'footnote' => 'This could be the actual title that your finished work will have or just a description of what you\'re trying to pay for, like "Canvases and paint" or "Fix theater sound system"',
        ],
        'type' => 'inputWithFootnote',
    ]) ?>

    <?= $this->Form->control(
        'category_id',
        ['empty' => true, 'required' => true],
    ) ?>

    <div class="form-group select required">
        <label for="description">
            Description of your project (please provide a detailed proposal, including goals, audience, and timeline)
        </label>
        <?= $this->Form->textarea(
            'description',
            [
                'id' => 'description',
                'required' => true,
                'type' => 'textarea',
            ],
        ) ?>
        <?= $this->Form->error('description') ?>
    </div>

    <?php foreach ($questions as $i => $question) : ?>
        <div class="form-group select required">
            <label for="<?= "question-$i" ?>">
                <?= $question->question ?>
            </label>
            <?= $this->Form->hidden("answers.$i.question_id", ['value' => $question->id]) ?>
            <?= $this->Form->textarea(
                "answers.$i.answer",
                [
                    'id' => "question-$i",
                    'required' => true,
                    'type' => 'textarea',
                ],
            ) ?>
            <?= $this->Form->error("answers.$i.answer") ?>
        </div>
    <?php endforeach; ?>
</fieldset>
