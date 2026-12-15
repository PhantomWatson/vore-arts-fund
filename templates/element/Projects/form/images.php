<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Project $project
 */

use App\Model\Entity\ProjectImage;

$requestData = (array)$this->getRequest()->getData();

// After a failed submission, re-populate with the submitted images rather than the saved ones
$preloadImageData = array_map(function (ProjectImage|array $image) {
    return [
        'caption' => $image['caption'] ?? '',
        'filename' => $image['filename'] ?? null,
        'id' => $image['id'] ?? null,
        'weight' => $image['weight'] ?? null,
    ];
}, $requestData['images'] ?? $project->images ?? []);
?>

<fieldset>
    <legend>
        Images
    </legend>
    <p>
        Have images to help convey what your project is? Upload up to five of them here.
    </p>
    <div id="image-uploader-root"></div>
    <p>
        Sexually explicit or disturbingly violent imagery may not be included in an application and may result
        in disqualification.
    </p>
    <script>
        window.preloadImages = <?= json_encode($preloadImageData) ?>;
        window.imageUploaderConfig = {type: 'projects'};
    </script>
</fieldset>
