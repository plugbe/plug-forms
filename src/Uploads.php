<?php

namespace Plug\Forms;

use Kirby\Cms\App;
use Kirby\Filesystem\F;
use Kirby\Filesystem\Mime;

/**
 * File uploads for `type: file` fields.
 *
 * Groundwork: files are validated (count, size, extension and the
 * detected MIME type must match the extension) and attached to the
 * notification email. They are not stored; the JSON log keeps only
 * name, size and type. The form needs `enctype="multipart/form-data"`.
 */
class Uploads
{
	/**
	 * Collects the uploaded files of all file fields
	 *
	 * @return array<string, list<array{name: string, tmp: string, size: int, type: string|null, error: int}>>
	 */
	public static function collect(Definition $form): array
	{
		$request = App::instance()->request()->files()->data();
		$files   = [];

		foreach ($form->fields as $name => $field) {
			if ($field['type'] !== 'file' || isset($request[$name]) === false) {
				continue;
			}

			foreach (static::flatten($request[$name]) as $file) {
				// an empty file input still sends an entry
				if ($file['error'] === UPLOAD_ERR_NO_FILE) {
					continue;
				}

				$files[$name][] = [
					'name'  => F::safeName($file['name']),
					'tmp'   => $file['tmp_name'],
					'size'  => (int)$file['size'],
					'type'  => is_file($file['tmp_name']) ? Mime::type($file['tmp_name'], F::extension($file['name'])) : null,
					'error' => (int)$file['error'],
				];
			}
		}

		return $files;
	}

	/**
	 * Returns an error message for the first invalid file, or null
	 */
	public static function validate(array $field, array $files): string|null
	{
		if ($files === []) {
			return in_array('required', $field['rules'], true)
				? Messages::resolve($field['messages']['required'] ?? $field['message'] ?? 'plug-forms.error.required')
				: null;
		}

		if (count($files) > $field['maxFiles']) {
			return Messages::resolve('plug-forms.error.file.count', ['max' => $field['maxFiles']]);
		}

		$accept = array_map('strtolower', $field['accept']);

		foreach ($files as $file) {
			if ($file['error'] !== UPLOAD_ERR_OK || is_uploaded_file($file['tmp']) === false) {
				return Messages::resolve('plug-forms.error.file.upload');
			}

			if ($file['size'] > $field['maxSize']) {
				return Messages::resolve('plug-forms.error.file.size', ['max' => F::niceSize($field['maxSize'])]);
			}

			$extension = strtolower(F::extension($file['name']));
			$expected  = Mime::fromExtension($extension);

			if (
				in_array($extension, $accept, true) === false ||
				$expected === null ||
				Mime::isAccepted($file['type'] ?? '', $expected) === false
			) {
				return Messages::resolve('plug-forms.error.file.type', ['types' => implode(', ', $accept)]);
			}
		}

		return null;
	}

	/**
	 * Email attachments for all valid uploads, named after the original file
	 *
	 * @return list<string>
	 */
	public static function attachments(Submission $submission): array
	{
		$attachments = [];

		foreach ($submission->files as $list) {
			foreach ($list as $file) {
				// PHPMailer names attachments after the path, so give the
				// temporary upload its safe original name in a private folder
				$dir  = sys_get_temp_dir() . '/plug-forms-' . $submission->id;
				$path = $dir . '/' . $file['name'];

				if (is_dir($dir) === false) {
					mkdir($dir, 0700, true);
				}

				if (move_uploaded_file($file['tmp'], $path) === true) {
					$attachments[] = $path;
				}
			}
		}

		return $attachments;
	}

	/**
	 * Removes the temporary attachment folder of a submission
	 */
	public static function cleanup(Submission $submission): void
	{
		$dir = sys_get_temp_dir() . '/plug-forms-' . $submission->id;

		if (is_dir($dir) === true) {
			array_map('unlink', glob($dir . '/*') ?: []);
			rmdir($dir);
		}
	}

	/**
	 * Turns `$_FILES` entries of single and `name[]` inputs into a list
	 */
	protected static function flatten(array $entry): array
	{
		if (is_array($entry['name'] ?? null) === false) {
			return isset($entry['name']) ? [$entry] : array_values($entry);
		}

		$files = [];

		foreach (array_keys($entry['name']) as $index) {
			$files[] = [
				'name'     => $entry['name'][$index],
				'type'     => $entry['type'][$index] ?? null,
				'tmp_name' => $entry['tmp_name'][$index],
				'error'    => $entry['error'][$index],
				'size'     => $entry['size'][$index],
			];
		}

		return $files;
	}
}
