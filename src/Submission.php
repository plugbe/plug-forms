<?php

namespace Plug\Forms;

use Kirby\Cms\App;
use Kirby\Cms\Page;
use Kirby\Toolkit\Str;

/**
 * One incoming form submission: the cleaned values of the
 * configured fields, uploaded files and request metadata
 */
class Submission
{
	public readonly string $id;
	public readonly string $date;
	public readonly array $data;
	public readonly array $files;
	public readonly string|null $ip;
	public readonly string|null $userAgent;
	public readonly string|null $language;
	public readonly Page|null $page;

	public function __construct(
		public readonly Definition $form,
		array $input,
		array $files = []
	) {
		$kirby = App::instance();

		$this->id        = Str::uuid();
		$this->date      = date(DATE_ATOM);
		$this->data      = $this->clean($input);
		$this->files     = $files;
		$this->ip        = $kirby->visitor()->ip();
		$this->userAgent = $kirby->visitor()->userAgent() ?: null;
		$this->language  = $kirby->language()?->code();
		$this->page      = is_string($input['_page'] ?? null) ? $kirby->page($input['_page']) : null;
	}

	/**
	 * Returns a cleaned value
	 */
	public function get(string $field, mixed $default = null): mixed
	{
		return $this->data[$field] ?? $default;
	}

	/**
	 * Field labels and display values, for email templates
	 *
	 * @return array<string, string>
	 */
	public function labelled(): array
	{
		$values = [];

		foreach ($this->form->fields as $name => $field) {
			if ($field['type'] === 'file') {
				$value = implode(', ', array_column($this->files[$name] ?? [], 'name'));
			} else {
				$value = $this->data[$name] ?? '';
				$value = is_array($value) ? implode(', ', $value) : $value;
			}

			$label = $field['label'] ?? Str::ucfirst($name);
			$values[Messages::resolve($label)] = $value;
		}

		return $values;
	}

	/**
	 * The submission as stored in the JSON log
	 */
	public function toArray(): array
	{
		$files = [];

		foreach ($this->files as $field => $list) {
			$files[$field] = array_map(
				fn (array $file) => ['name' => $file['name'], 'size' => $file['size'], 'type' => $file['type']],
				$list
			);
		}

		return [
			'id'        => $this->id,
			'form'      => $this->form->name,
			'date'      => $this->date,
			'language'  => $this->language,
			'page'      => $this->page?->id(),
			'ip'        => $this->ip,
			'userAgent' => $this->userAgent,
			'data'      => $this->data,
			'files'     => $files,
		];
	}

	/**
	 * Keeps only configured, non-file fields and normalizes their values:
	 * strings are trimmed and stripped of control characters,
	 * arrays only survive for `multiple` fields
	 */
	protected function clean(array $input): array
	{
		$maxLength = App::instance()->option('plug.forms.maxLength', 10000);
		$data      = [];

		foreach ($this->form->fields as $name => $field) {
			if ($field['type'] === 'file') {
				continue;
			}

			$value = $input[$name] ?? null;

			if (is_array($value) === true) {
				$value = $field['multiple'] === true
					? array_values(array_filter(array_map(fn ($item) => static::cleanString($item, $maxLength), $value), fn ($item) => $item !== ''))
					: static::cleanString(reset($value), $maxLength);
			} else {
				$value = static::cleanString($value, $maxLength);
			}

			$data[$name] = $value;
		}

		return $data;
	}

	protected static function cleanString(mixed $value, int $maxLength): string
	{
		if (is_scalar($value) === false) {
			return '';
		}

		// remove control characters except tab and line breaks
		$value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$value) ?? '';

		return mb_substr(trim($value), 0, $maxLength);
	}
}
