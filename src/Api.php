<?php

namespace Plug\Forms;

use Kirby\Cms\App;
use Kirby\Exception\NotFoundException;
use Kirby\Exception\PermissionException;
use Kirby\Toolkit\Str;

/**
 * Panel API for reading submissions (used by plug-panelforms):
 *
 * - GET /api/plug-forms/forms                    names and counts
 * - GET /api/plug-forms/forms/<form>/submissions newest first, `?page=` and `?limit=`,
 *   with `fields`: the configured field names and their labels, in config order
 *
 * Kirby's API requires a logged-in user; Panel access is checked on top.
 */
class Api
{
	public static function routes(): array
	{
		return [
			[
				'pattern' => 'plug-forms/forms',
				'method'  => 'GET',
				'action'  => function () {
					Api::authorize();

					$configured = array_keys(App::instance()->option('plug.forms.forms', []));
					$names      = array_values(array_unique([...$configured, ...Log::forms()]));

					return array_map(fn ($name) => [
						'name'  => $name,
						'count' => count(Log::read($name)),
					], $names);
				}
			],
			[
				'pattern' => 'plug-forms/forms/(:any)/submissions',
				'method'  => 'GET',
				'action'  => function (string $form) {
					Api::authorize();

					if (in_array($form, [...array_keys(App::instance()->option('plug.forms.forms', [])), ...Log::forms()], true) === false) {
						throw new NotFoundException(message: 'The form "' . $form . '" does not exist');
					}

					$request = App::instance()->request();
					$entries = Log::read($form);
					$limit   = max(1, min(500, (int)$request->get('limit', 100)));
					$page    = max(1, (int)$request->get('page', 1));

					return [
						'form'       => $form,
						'total'      => count($entries),
						'page'       => $page,
						'limit'      => $limit,
						'fields'     => Api::fields($form),
						'data'       => array_slice($entries, ($page - 1) * $limit, $limit),
					];
				}
			],
		];
	}

	/**
	 * Field names and their (translated) labels of a configured form;
	 * empty for a form that only has a log left
	 *
	 * @return array<string, string>
	 */
	public static function fields(string $form): array
	{
		try {
			$definition = Definition::find($form);
		} catch (NotFoundException) {
			return [];
		}

		$fields = [];

		foreach ($definition->fields as $name => $field) {
			$fields[$name] = Messages::resolve($field['label'] ?? Str::ucfirst($name));
		}

		return $fields;
	}

	public static function authorize(): void
	{
		$user = App::instance()->user();

		if ($user === null || $user->role()->permissions()->for('access', 'panel') !== true) {
			throw new PermissionException(message: 'You are not allowed to read form submissions');
		}
	}
}
