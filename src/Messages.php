<?php

namespace Plug\Forms;

/**
 * Resolves user-facing messages: a configured value is used as a
 * translation key when one exists, otherwise as literal text
 */
class Messages
{
	/**
	 * Default message per validation rule; unknown rules fall back to `invalid`
	 */
	public const array RULES = [
		'required'  => 'plug-forms.error.required',
		'email'     => 'plug-forms.error.email',
		'url'       => 'plug-forms.error.url',
		'maxLength' => 'plug-forms.error.maxLength',
		'minLength' => 'plug-forms.error.minLength',
		'accepted'  => 'plug-forms.error.accepted',
		'in'        => 'plug-forms.error.in',
	];

	public static function resolve(string|null $message, array $data = []): string
	{
		$message ??= '';
		$text = t($message, $message);

		foreach ($data as $key => $value) {
			$text = str_replace('{' . $key . '}', (string)$value, $text);
		}

		return $text;
	}

	public static function rule(string $rule, array $data = []): string
	{
		return static::resolve(static::RULES[$rule] ?? 'plug-forms.error.invalid', $data);
	}
}
