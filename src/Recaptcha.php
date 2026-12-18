<?php

namespace Plug\Forms;

use Kirby\Cms\App;
use Kirby\Http\Remote;
use Throwable;

/**
 * Google reCAPTCHA v3: active as soon as both keys are configured
 */
class Recaptcha
{
	protected const string VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

	public static function active(): bool
	{
		return static::siteKey() !== null && static::secret() !== null;
	}

	public static function siteKey(): string|null
	{
		return App::instance()->option('plug.forms.recaptcha.siteKey') ?: null;
	}

	/**
	 * The action name the token must be created for,
	 * reCAPTCHA allows letters, slashes and underscores
	 */
	public static function action(string $form): string
	{
		return 'plug_forms_' . preg_replace('/[^A-Za-z_]/', '_', $form);
	}

	/**
	 * Verifies a token with Google
	 */
	public static function verify(string|null $token, string $form): bool
	{
		if ($token === null || $token === '' || strlen($token) > 4000) {
			return false;
		}

		$kirby = App::instance();

		try {
			$response = Remote::post(static::VERIFY_URL, [
				'data' => [
					'secret'   => static::secret(),
					'response' => $token,
					'remoteip' => $kirby->visitor()->ip(),
				],
				'timeout' => 10,
			]);

			$result = $response->code() === 200 ? $response->json() : null;
		} catch (Throwable) {
			return false;
		}

		if (is_array($result) === false || ($result['success'] ?? false) !== true) {
			return false;
		}

		$minScore = (float)$kirby->option('plug.forms.recaptcha.minScore', 0.5);
		$host     = $kirby->request()->url()->host();

		return
			(float)($result['score'] ?? 0) >= $minScore &&
			($result['action'] ?? null) === static::action($form) &&
			// the hostname is empty for keys that skip domain validation
			in_array($result['hostname'] ?? '', [$host, ''], true);
	}

	protected static function secret(): string|null
	{
		return App::instance()->option('plug.forms.recaptcha.secret') ?: null;
	}
}
