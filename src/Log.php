<?php

namespace Plug\Forms;

use Kirby\Cms\App;
use Kirby\Data\Json;
use Kirby\Filesystem\Dir;
use RuntimeException;

/**
 * Stores submissions as JSON Lines: one JSON object per line in
 * `site/logs/forms/<form>.jsonl`. Appending needs no read of the
 * file, and a broken line never takes the others down with it.
 */
class Log
{
	public static function root(): string
	{
		$kirby = App::instance();

		return $kirby->option('plug.forms.logs') ?? $kirby->root('logs') . '/forms';
	}

	public static function file(string $form): string
	{
		return static::root() . '/' . basename($form) . '.jsonl';
	}

	public static function write(Submission $submission): void
	{
		Dir::make(static::root());

		$line    = Json::encode($submission->toArray(), pretty: false) . "\n";
		$written = file_put_contents(static::file($submission->form->name), $line, FILE_APPEND | LOCK_EX);

		if ($written === false) {
			throw new RuntimeException('The submission could not be logged');
		}
	}

	/**
	 * Returns the logged submissions of a form, newest first
	 *
	 * @return list<array>
	 */
	public static function read(string $form): array
	{
		$file = static::file($form);

		if (is_file($file) === false) {
			return [];
		}

		$entries = [];

		foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
			$entry = json_decode($line, true);

			if (is_array($entry) === true) {
				$entries[] = $entry;
			}
		}

		return array_reverse($entries);
	}

	/**
	 * Names of all forms that have a log
	 *
	 * @return list<string>
	 */
	public static function forms(): array
	{
		$files = glob(static::root() . '/*.jsonl') ?: [];

		return array_map(fn ($file) => basename($file, '.jsonl'), $files);
	}
}
