<?php
/**
 * @var array<string, string> $fields Label => value
 * @var \Plug\Forms\Submission $submission
 * @var string $siteTitle
 */
?>
<!DOCTYPE html>
<html>
<body style="margin:0;padding:24px;background:#f5f5f5;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1a1a1a">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;margin:0 auto;background:#ffffff;border-radius:6px">
		<tr>
			<td style="padding:24px 24px 8px">
				<p style="margin:0"><?= esc(t('plug-forms.email.intro')) ?> <strong><?= esc($siteTitle) ?></strong></p>
			</td>
		</tr>
		<?php foreach ($fields as $label => $value): ?>
		<tr>
			<td style="padding:8px 24px">
				<p style="margin:0;font-size:13px;color:#666666"><?= esc($label) ?></p>
				<p style="margin:0;white-space:pre-wrap"><?= esc($value) ?></p>
			</td>
		</tr>
		<?php endforeach ?>
		<tr>
			<td style="padding:16px 24px 24px;font-size:12px;color:#888888">
				<?= esc($submission->date) ?><?php if ($submission->page): ?> · <a href="<?= esc($submission->page->url(), 'attr') ?>" style="color:#888888"><?= esc($submission->page->url()) ?></a><?php endif ?>
			</td>
		</tr>
	</table>
</body>
</html>
