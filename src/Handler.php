<?php

namespace Plug\Forms;

use Kirby\Cms\App;
use Kirby\Cms\Page;
use Kirby\Exception\NotFoundException;
use Kirby\Http\Response;
use Throwable;

/**
 * Handles `POST /forms/<name>`, from a plain form post or from
 * the JS module (which asks for JSON). Both run the same guards,
 * validation and actions; only the response differs.
 */
class Handler
{
	public static function route(string $name): Response
	{
		$kirby = App::instance();
		$json  = static::wantsJson();

		try {
			$form = Definition::find($name);
		} catch (NotFoundException) {
			return Response::json(['ok' => false, 'message' => 'Not found'], 404);
		}

		$input = $kirby->request()->body()->data();

		// Kirby's language router turns exceptions into a page render,
		// which a JS submit would read as success: answer every error here
		try {
			$result = static::process($form, $input, $json);
		} catch (Throwable $error) {
			error_log('plug-forms: ' . $error->getMessage());

			// with debug on, show the cause instead of the generic message
			$result = $kirby->option('debug') === true
				? new Result(ok: false, status: 500, message: $error::class . ': ' . $error->getMessage())
				: Result::failed();
		}

		if ($json === true) {
			return Response::json($result->toArray(), $result->status, headers: [
				'Cache-Control' => 'no-store',
			]);
		}

		return static::redirect($form, $input, $result);
	}

	/**
	 * A fresh CSRF token, for pages that were served from a cache
	 */
	public static function token(string $name): Response
	{
		try {
			Definition::find($name);
		} catch (NotFoundException) {
			return Response::json(['ok' => false], 404);
		}

		return Response::json(['csrf' => csrf()], 200, headers: [
			'Cache-Control' => 'no-store',
		]);
	}

	public static function process(Definition $form, array $input, bool $json): Result
	{
		if ($blocked = Guard::check($form, $input, $json)) {
			return $blocked->isSpam() ? static::success($form) : $blocked;
		}

		$submission = new Submission($form, $input, Uploads::collect($form));

		if ($errors = Validator::validate($submission)) {
			return Result::invalid($errors);
		}

		// log first, so a failing mail server never loses a submission
		if ($form->log === true) {
			Log::write($submission);
		}

		Mailer::send($submission);

		foreach ($form->actions as $action) {
			$action($submission);
		}

		Guard::hit($form);

		App::instance()->trigger('plug-forms.submit:after', ['submission' => $submission]);

		return static::success($form);
	}

	protected static function success(Definition $form): Result
	{
		$redirect = $form->redirect !== null ? App::instance()->page($form->redirect)?->url() : null;

		return Result::success(Messages::resolve($form->message ?? 'plug-forms.success'), $redirect);
	}

	/**
	 * Post/Redirect/Get: refreshing the next page never resends the form.
	 * The state is flashed as plain arrays (Kirby 6 sessions keep no objects).
	 */
	protected static function redirect(Definition $form, array $input, Result $result): Response
	{
		if ($result->ok === true && $result->redirect !== null) {
			return Response::redirect($result->redirect, 303);
		}

		$old = [];

		if ($result->ok === false) {
			foreach ($form->fields as $field => $config) {
				if ($config['type'] !== 'file' && isset($input[$field]) === true) {
					$old[$field] = $input[$field];
				}
			}
		}

		App::instance()->session()->set(Form::sessionKey($form->name), [
			'ok'      => $result->ok,
			'message' => $result->message,
			'errors'  => $result->errors,
			'old'     => $old,
		]);

		return Response::redirect(static::returnUrl($input) . '#' . Form::id($form->name), 303);
	}

	/**
	 * The page the form was sent from. Only a page ID is accepted,
	 * so the redirect can never leave the site.
	 */
	protected static function returnUrl(array $input): string
	{
		$kirby = App::instance();
		$page  = is_string($input['_page'] ?? null) ? $kirby->page($input['_page']) : null;

		return $page instanceof Page ? $page->url() : $kirby->site()->url();
	}

	protected static function wantsJson(): bool
	{
		$request = App::instance()->request();

		return
			str_contains($request->header('Accept') ?? '', 'application/json') ||
			$request->header('X-Requested-With') === 'XMLHttpRequest';
	}
}
