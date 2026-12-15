<?php
/**
 * @var \App\View\AppView $this
 * @var list<array{
 *      caption: string,
 *      filename: string,
 *      id: int|null,
 *      weight: int|null
 *  }> $preloadImageData
 */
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
