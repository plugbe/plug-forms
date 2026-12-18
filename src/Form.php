<?php

namespace Plug\Forms;

use Kirby\Cms\App;
use Kirby\Toolkit\Html;

/**
 * Template helper for a configured form: `$form = plugForm('contact')`.
 * Markup stays in the project; this provides the action URL, hidden
 * fields and the state of a plain (non-JS) submission after its redirect.
 */
class Form
{
	/** @var array<string, static> */
	protected static array $instances = [];

	protected array $state;

	public function __construct(
		public readonly Definition $definition
	) {
		// flash state: shown once, after the redirect of a plain submission
		$this->state = App::instance()->session()->pull(static::sessionKey($definition->name), []) ?: [];
	}

	/**
	 * One instance per form and request, so the flashed state survives
	 * several `plugForm()` calls in one template
	 */
	public static function for(string $name): static
	{
		return static::$instances[$name] ??= new static(Definition::find($name));
	}

	public static function id(string $name): string
	{
		return 'form-' . $name;
	}

	public static function sessionKey(string $name): string
	{
		return 'plug-forms.' . $name;
	}

	public function name(): string
	{
		return $this->definition->name;
	}

	/**
	 * The fixed, language-aware route; never the page URL
	 */
	public function action(): string
	{
		$kirby = App::instance();
		$base  = $kirby->language()?->url() ?? $kirby->url();

		return rtrim($base, '/') . '/forms/' . $this->name();
	}

	/**
	 * All attributes of the <form> tag, e.g. `<form <?= $form->attr(['class' => 'contact']) ?>>`
	 */
	public function attr(array $attr = []): string
	{
		$attr = [
			'id'             => static::id($this->name()),
			'action'         => $this->action(),
			'method'         => 'post',
			'enctype'        => $this->definition->hasUploads() ? 'multipart/form-data' : null,
			'data-plug-form' => $this->name(),
			'data-recaptcha' => $this->definition->recaptcha ? Recaptcha::siteKey() : null,
			'data-recaptcha-action' => $this->definition->recaptcha ? Recaptcha::action($this->name()) : null,
			'data-success'   => $this->succeeded() ? 'true' : null,
			// messages the JS needs when there is no server response to read
			'data-error-failed'  => Messages::resolve('plug-forms.error.failed'),
			'data-error-network' => Messages::resolve('plug-forms.error.network'),
			...$attr,
		];

		return Html::attr($attr);
	}

	/**
	 * CSRF token, honeypot, signed timestamp, page reference and
	 * (with reCAPTCHA) the token field plus a <noscript> notice
	 */
	public function hidden(): string
	{
		// a page with a form must not be served from a cache
		App::instance()->response()->cache(false);

		return snippet('plug-forms/hidden', ['form' => $this], return: true);
	}

	/**
	 * The value sent with a failed plain submission, HTML-escaped
	 * (quotes included, so it is safe in quoted attributes and in <textarea>)
	 */
	public function old(string $field, string $default = ''): string
	{
		$value = $this->state['old'][$field] ?? $default;

		return esc(is_array($value) ? implode(', ', $value) : (string)$value);
	}

	/**
	 * Whether a checkbox/radio/option value was sent with a failed plain submission
	 */
	public function checked(string $field, string $value = 'on'): bool
	{
		$old = $this->state['old'][$field] ?? null;

		return is_array($old) ? in_array($value, $old, true) : $old === $value;
	}

	public function error(string $field): string|null
	{
		return $this->state['errors'][$field] ?? null;
	}

	public function errors(): array
	{
		return $this->state['errors'] ?? [];
	}

	public function invalid(string $field): bool
	{
		return $this->error($field) !== null;
	}

	/**
	 * `aria-invalid` and `aria-describedby` for a field,
	 * pointing at the element with the id `errorId($field)`
	 */
	public function aria(string $field): string
	{
		return Html::attr([
			'aria-invalid'     => $this->invalid($field) ? 'true' : null,
			'aria-describedby' => $this->errorId($field),
		]);
	}

	public function errorId(string $field): string
	{
		return static::id($this->name()) . '-error-' . $field;
	}

	public function succeeded(): bool
	{
		return ($this->state['ok'] ?? null) === true;
	}

	public function failed(): bool
	{
		return ($this->state['ok'] ?? null) === false;
	}

	/**
	 * The status message after a plain submission (success or general error)
	 */
	public function message(): string|null
	{
		return $this->state['message'] ?? null;
	}

	public function recaptcha(): bool
	{
		return $this->definition->recaptcha;
	}
}
