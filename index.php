<?php

use Kirby\Cms\App as Kirby;
use Plug\Forms\Api;
use Plug\Forms\Form;
use Plug\Forms\Handler;

// Plain class autoloader, so the plugin works as a git submodule
// without Composer. A Composer install uses composer.json's autoloader.
spl_autoload_register(function (string $class): void {
	if (str_starts_with($class, 'Plug\\Forms\\') === false) {
		return;
	}

	$file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, 11)) . '.php';

	if (is_file($file) === true) {
		require $file;
	}
});

if (function_exists('plugForm') === false) {
	/**
	 * Returns the template helper for a configured form
	 */
	function plugForm(string $name): Form
	{
		return Form::for($name);
	}
}

Kirby::plugin(
	name: 'plug/forms',
	version: '0.2.0',
	extends: [
		'options' => [
			// sender of every notification email; change per site before go-live
			'from'      => 'helpdesk@plug.be',
			'fromName'  => null,
			// default recipient when a form sets no `email.to` of its own
			'to'        => 'form@plug.be',
			// always added as BCC to every notification email
			'bcc'       => 'form@plug.be',
			// Google reCAPTCHA v3: set both keys to protect every form
			'recaptcha' => [
				'siteKey'  => null,
				'secret'   => null,
				'minScore' => 0.5,
			],
			// successful submissions per visitor (hashed IP) and form
			'rateLimit' => [
				'max'     => 5,
				'minutes' => 10,
			],
			// minimum seconds between rendering and sending a form
			'minTime'   => 3,
			// maximum length of a single text value
			'maxLength' => 10000,
			// folder for the JSON submission logs
			'logs'      => null,
			// form definitions, keyed by form name
			'forms'     => [],
			// activates the plugin cache (used for rate limiting)
			'cache'     => true,
		],
		'routes' => [
			[
				'pattern'  => 'forms/(:any)',
				'method'   => 'POST',
				'language' => '*',
				'action'   => function (...$args) {
					return Handler::route(array_pop($args));
				}
			],
			[
				'pattern'  => 'forms/(:any)/token',
				'method'   => 'GET',
				'language' => '*',
				'action'   => function (...$args) {
					return Handler::token(array_pop($args));
				}
			],
		],
		'api' => [
			'routes' => Api::routes(),
		],
		'snippets' => [
			'plug-forms/hidden' => __DIR__ . '/snippets/hidden.php',
			'plug-forms/script' => __DIR__ . '/snippets/script.php',
		],
		'templates' => [
			'emails/plug-forms.html' => __DIR__ . '/templates/emails/plug-forms.html.php',
			'emails/plug-forms.text' => __DIR__ . '/templates/emails/plug-forms.text.php',
		],
		'translations' => [
			'nl' => require __DIR__ . '/translations/nl.php',
			'fr' => require __DIR__ . '/translations/fr.php',
			'en' => require __DIR__ . '/translations/en.php',
		],
	]
);
