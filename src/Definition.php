<?php

namespace Plug\Forms;

use Kirby\Cms\App;
use Kirby\Exception\NotFoundException;

/**
 * A form as configured in `plug.forms.forms`, with defaults applied
 */
class Definition
{
	public readonly array $fields;
	public readonly array|false $email;
	public readonly bool $log;
	public readonly string|null $redirect;
	public readonly string|null $message;
	public readonly bool $recaptcha;
	public readonly array $actions;

	public function __construct(
		public readonly string $name,
		array $config
	) {
		$this->fields    = static::normalizeFields($config['fields'] ?? []);
		$this->email     = static::normalizeEmail($config['email'] ?? []);
		$this->log       = ($config['log'] ?? true) !== false;
		$this->redirect  = $config['redirect'] ?? null;
		$this->message   = $config['message'] ?? null;
		$this->recaptcha = ($config['recaptcha'] ?? true) !== false && Recaptcha::active();
		$this->actions   = $config['actions'] ?? [];
	}

	/**
	 * Finds the definition of a configured form
	 *
	 * @throws \Kirby\Exception\NotFoundException
	 */
	public static function find(string $name): static
	{
		$forms = App::instance()->option('plug.forms.forms', []);

		if (is_array($forms[$name] ?? null) === false) {
			throw new NotFoundException(message: 'The form "' . $name . '" is not configured');
		}

		return new static($name, $forms[$name]);
	}

	/**
	 * Whether any field takes a file upload
	 */
	public function hasUploads(): bool
	{
		foreach ($this->fields as $field) {
			if ($field['type'] === 'file') {
				return true;
			}
		}

		return false;
	}

	protected static function normalizeEmail(array|bool $email): array|false
	{
		if ($email === false) {
			return false;
		}

		return ($email === true ? [] : $email) + [
			'to'       => null,
			'subject'  => null,
			'replyTo'  => 'email',
			'template' => 'plug-forms',
		];
	}

	protected static function normalizeFields(array $fields): array
	{
		$normalized = [];

		foreach ($fields as $name => $field) {
			// allow `'fields' => ['name', 'email' => [...]]`
			if (is_int($name) === true) {
				$name  = $field;
				$field = [];
			}

			$field += [
				'type'      => 'text',
				'label'     => null,
				'rules'     => [],
				'message'   => null,
				'messages'  => [],
				'multiple'  => false,
				'maxLength' => null,
			];

			if ($field['type'] === 'file') {
				$field += [
					'accept'  => ['pdf', 'jpg', 'jpeg', 'png'],
					'maxSize' => 5 * 1024 * 1024,
					'maxFiles' => 1,
				];
			}

			$normalized[$name] = $field;
		}

		return $normalized;
	}
}
