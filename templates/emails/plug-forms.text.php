<?php
/**
 * @var array<string, string> $fields Label => value
 * @var \Plug\Forms\Submission $submission
 * @var string $siteTitle
 */
?>
<?= t('plug-forms.email.intro') ?> <?= $siteTitle ?>

<?php foreach ($fields as $label => $value): ?>
<?= $label ?>: <?= $value ?>

<?php endforeach ?>
--
<?= $submission->date ?> · <?= $submission->page?->url() ?? '' ?>
