<?php

use Plug\Forms\Guard;

/** @var \Plug\Forms\Form $form */
?>
<input type="hidden" name="csrf_token" value="<?= csrf() ?>">
<input type="hidden" name="<?= Guard::TIMESTAMP ?>" value="<?= Guard::timestamp() ?>">
<input type="hidden" name="_page" value="<?= esc($page?->id() ?? '', 'attr') ?>">
<div class="plug-forms-hp" aria-hidden="true" style="position:absolute!important;left:-9999px!important;width:1px;height:1px;overflow:hidden">
	<label for="<?= $form::id($form->name()) ?>-<?= Guard::HONEYPOT ?>">Website</label>
	<input type="text" id="<?= $form::id($form->name()) ?>-<?= Guard::HONEYPOT ?>" name="<?= Guard::HONEYPOT ?>" value="" tabindex="-1" autocomplete="off">
</div>
<?php if ($form->recaptcha()): ?>
<input type="hidden" name="<?= Guard::RECAPTCHA ?>" value="">
<noscript><p class="plug-forms-noscript"><?= t('plug-forms.error.javascript') ?></p></noscript>
<?php endif ?>
