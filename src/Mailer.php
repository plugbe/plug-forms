<?php

namespace Plug\Forms;

use Kirby\Cms\App;
use Kirby\Toolkit\A;
use Kirby\Toolkit\V;

/**
 * Sends the notification email of a submission.
 * The sender is always our own address (SPF/DMARC); the visitor
 * becomes Reply-To. The global `bcc` is added to every email.
 */
class Mailer
{
	public static function send(Submission $submission): void
	{
		$kirby  = App::instance();
		$config = $submission->form->email;

		if ($config === false) {
			return;
		}

		$replyTo = $config['replyTo'] !== null ? $submission->get($config['replyTo']) : null;
		$site    = $kirby->site()->title()->value();

		$props = [
			'template' => $config['template'],
			'from'     => $kirby->option('plug.forms.from'),
			'to'       => $config['to'] ?? $kirby->option('plug.forms.to'),
			'bcc'      => A::wrap($kirby->option('plug.forms.bcc', [])),
			'subject'  => Messages::resolve($config['subject'] ?? 'plug-forms.email.subject', [
				'form' => $submission->form->name,
				'site' => $site,
			]),
			'data' => [
				'submission' => $submission,
				'fields'     => $submission->labelled(),
				// not `site`: Kirby 6 passes its globals to email templates
				'siteTitle'  => $site,
			],
			'attachments' => Uploads::attachments($submission),
		];

		if ($fromName = $kirby->option('plug.forms.fromName')) {
			$props['fromName'] = $fromName;
		}

		// only a valid single address may end up in a mail header
		if (is_string($replyTo) === true && V::email($replyTo) === true) {
			$props['replyTo'] = $replyTo;
		}

		// don't send the BCC copy to an address that already receives it
		$props['bcc'] = array_values(array_diff($props['bcc'], A::wrap($props['to'])));

		try {
			$kirby->email($props);
		} finally {
			Uploads::cleanup($submission);
		}
	}
}
