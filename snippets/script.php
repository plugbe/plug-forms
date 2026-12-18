<?php
/**
 * Loads the plug-forms JS module. Place it once, before </body>.
 * reCAPTCHA is loaded by the module itself, on the first interaction with a form.
 */
$asset = kirby()->plugin('plug/forms')->asset('forms.js');
?>
<?php // the media URL already changes whenever the file changes ?>
<script type="module" src="<?= $asset->url() ?>"></script>
