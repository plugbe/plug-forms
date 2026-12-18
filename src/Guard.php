<?php

namespace Plug\Forms;

use Kirby\Cms\App;

/**
 * Spam and abuse protection, run before validation.
 * Every check returns null when it passes, or a Result to send back.
 */
class Guard
{
	/** Name of the hidden honeypot field; must stay empty */
	public const string HONEYPOT = 'website';

	/** Name of the hidden, signed render timestamp */
	public const string TIMESTAMP = '_t';

	/** Name of the hidden reCAPTCHA token field */
	public const string RECAPTCHA = '_recaptcha';

	public static function check(Definition $form, array $input, bool $json): Result|null
	{
		return
			static::origin() ??
			static::csrf($input) ??
			static::honeypot($input) ??
			static::minTime($input) ??
			static::recaptcha($form, $input, $json) ??
			static::rateLimit($form);
	}

	/**
	 * A signed timestamp: `time.hmac(time, csrf token)`.
	 * Signing with the session's CSRF token needs no extra secret.
	 */
	public static function timestamp(): string
	{
		$time = (string)time();

		return $time . '.' . hash_hmac('sha256', $time, csrf());
	}

	/**
	 * Counts a successful submission for the rate limit
	 */
	public static function hit(Definition $form): void
	{
		$cache   = App::instance()->cache('plug.forms');
		$key     = static::rateKey($form);
		$minutes = (int)option('plug.forms.rateLimit.minutes', 10);
		$hits    = $cache->get($key, 0);

		$cache->set($key, $hits + 1, $minutes);
	}

	/**
	 * Cross-site posts send a foreign Origin header
	 */
	protected static function origin(): Result|null
	{
		$kirby  = App::instance();
		$origin = $kirby->request()->header('Origin');

		if ($origin === null || $origin === 'null') {
			return null;
		}

		$host = parse_url($origin, PHP_URL_HOST);

		return $host === $kirby->request()->url()->host()
			? null
			: Result::blocked('plug-forms.error.blocked');
	}

	protected static function csrf(array $input): Result|null
	{
		$token = $input['csrf_token'] ?? null;

		return is_string($token) === true && csrf($token) === true
			? null
			: Result::blocked('plug-forms.error.expired');
	}

	/**
	 * Bots fill every field; pretend success so they don't adapt
	 */
	protected static function honeypot(array $input): Result|null
	{
		return empty($input[static::HONEYPOT]) === true ? null : Result::spam();
	}

	protected static function minTime(array $input): Result|null
	{
		$min   = (int)option('plug.forms.minTime', 3);
		$value = $input[static::TIMESTAMP] ?? null;

		if ($min <= 0) {
			return null;
		}

		if (is_string($value) === false || str_contains($value, '.') === false) {
			return Result::blocked('plug-forms.error.expired');
		}

		[$time, $signature] = explode('.', $value, 2);

		if (hash_equals(hash_hmac('sha256', $time, csrf()), $signature) === false) {
			return Result::blocked('plug-forms.error.expired');
		}

		return time() - (int)$time < $min ? Result::blocked('plug-forms.error.tooFast') : null;
	}

	protected static function recaptcha(Definition $form, array $input, bool $json): Result|null
	{
		if ($form->recaptcha === false) {
			return null;
		}

		// reCAPTCHA needs JavaScript, so a plain POST can't carry a token
		if ($json === false) {
			return Result::blocked('plug-forms.error.javascript');
		}

		return Recaptcha::verify($input[static::RECAPTCHA] ?? null, $form->name)
			? null
			: Result::blocked('plug-forms.error.recaptcha');
	}

	protected static function rateLimit(Definition $form): Result|null
	{
		$max = (int)option('plug.forms.rateLimit.max', 5);

		if ($max <= 0) {
			return null;
		}

		$hits = App::instance()->cache('plug.forms')->get(static::rateKey($form), 0);

		return $hits >= $max ? Result::blocked('plug-forms.error.rateLimit', 429) : null;
	}

	/**
	 * The visitor's IP is hashed, so the cache holds no personal data
	 */
	protected static function rateKey(Definition $form): string
	{
		$kirby = App::instance();
		$ip    = $kirby->visitor()->ip() ?? 'unknown';

		// a per-installation key, so the hashes can't be matched across sites
		return 'rate/' . $form->name . '/' . hash_hmac('sha256', $ip, $kirby->root('index') . '|plug-forms');
	}
}
