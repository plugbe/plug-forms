<?php

namespace Plug\Forms;

use Kirby\Toolkit\V;

/**
 * Validates a submission against the field rules of its form.
 * Rules are Kirby validators (`V::*`), e.g. `'required'`, `'email'`
 * or `'maxLength' => 500`. One message per field: the first failing rule wins.
 */
class Validator
{
	/**
	 * @return array<string, string> Field name => error message
	 */
	public static function validate(Submission $submission): array
	{
		$errors = [];

		foreach ($submission->form->fields as $name => $field) {
			$error = $field['type'] === 'file'
				? Uploads::validate($field, $submission->files[$name] ?? [])
				: static::field($field, $submission->data[$name] ?? null);

			if ($error !== null) {
				$errors[$name] = $error;
			}
		}

		return $errors;
	}

	protected static function field(array $field, mixed $value): string|null
	{
		$rules = $field['rules'];

		if ($field['maxLength'] !== null) {
			$rules['maxLength'] = $field['maxLength'];
		}

		$filled = $value !== null && $value !== '' && $value !== [];

		foreach ($rules as $rule => $options) {
			if (is_int($rule) === true) {
				$rule    = $options;
				$options = [];
			}

			$options = is_array($options) ? $options : [$options];

			if ($rule === 'required') {
				$valid = $filled;
			} elseif ($filled === false) {
				// optional fields that are empty skip the other rules
				continue;
			} else {
				$values = is_array($value) ? $value : [$value];
				$valid  = true;

				foreach ($values as $item) {
					$valid = $valid && V::$rule($item, ...$options) === true;
				}
			}

			if ($valid === false) {
				return static::message($field, $rule, $options);
			}
		}

		return null;
	}

	protected static function message(array $field, string $rule, array $options): string
	{
		// `{value}` is the rule's option, e.g. the length of `maxLength`;
		// list options like the values of `in` are joined
		$option = $options[0] ?? '';
		$data   = ['value' => is_array($option) ? implode(', ', array_map('strval', $option)) : (string)$option];

		if (isset($field['messages'][$rule]) === true) {
			return Messages::resolve($field['messages'][$rule], $data);
		}

		if ($field['message'] !== null) {
			return Messages::resolve($field['message'], $data);
		}

		return Messages::rule($rule, $data);
	}
}
