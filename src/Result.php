<?php

namespace Plug\Forms;

/**
 * The outcome of a submission, sent back as JSON or
 * as a redirect with the state flashed into the session
 */
class Result
{
	public function __construct(
		public readonly bool $ok,
		public readonly int $status = 200,
		public readonly string|null $message = null,
		public readonly array $errors = [],
		public readonly string|null $redirect = null,
	) {
	}

	public static function success(string|null $message, string|null $redirect = null): static
	{
		return new static(ok: true, message: $message, redirect: $redirect);
	}

	public static function invalid(array $errors): static
	{
		return new static(ok: false, status: 422, message: Messages::resolve('plug-forms.error.invalid'), errors: $errors);
	}

	public static function blocked(string $message, int $status = 403): static
	{
		return new static(ok: false, status: $status, message: Messages::resolve($message));
	}

	public static function failed(): static
	{
		return new static(ok: false, status: 500, message: Messages::resolve('plug-forms.error.failed'));
	}

	/**
	 * Marks a submission as spam; the handler turns it into
	 * a regular-looking success, so bots don't adapt
	 */
	public static function spam(): static
	{
		return new static(ok: true, status: 202);
	}

	public function isSpam(): bool
	{
		return $this->ok === true && $this->status === 202;
	}

	public function toArray(): array
	{
		return array_filter([
			'ok'       => $this->ok,
			'message'  => $this->message,
			'errors'   => $this->errors === [] ? null : $this->errors,
			'redirect' => $this->redirect,
		], fn ($value) => $value !== null);
	}
}
