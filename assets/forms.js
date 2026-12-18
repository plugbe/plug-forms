/**
 * plug-forms: sends every `form[data-plug-form]` without a page refresh.
 *
 * Without this script the same forms still work as plain POST
 * submissions (except forms protected by reCAPTCHA, which need JS).
 *
 * Markup hooks:
 * - [data-error-for="field"]  receives that field's error message
 * - [data-form-status]        receives the success or general error message;
 *                             inside the form, or anywhere as [data-form-status="<form>"]
 *
 * Events, dispatched on the form (detail: { form, data, response }):
 * - plug-forms:submit   cancelable, before sending
 * - plug-forms:success  cancelable; preventDefault() skips the default
 *                       success handling (redirect, or hide form + show message)
 * - plug-forms:error    validation, guard or network errors
 */

const recaptchaScripts = new Map();

/**
 * Loads the reCAPTCHA v3 script once per site key
 */
const loadRecaptcha = (siteKey) => {
	if (recaptchaScripts.has(siteKey) === false) {
		recaptchaScripts.set(siteKey, new Promise((resolve, reject) => {
			const script = document.createElement('script');
			script.src = `https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(siteKey)}`;
			script.async = true;
			script.onload = () => window.grecaptcha.ready(() => resolve(window.grecaptcha));
			script.onerror = () => {
				recaptchaScripts.delete(siteKey);
				reject(new Error('reCAPTCHA could not be loaded'));
			};
			document.head.append(script);
		}));
	}

	return recaptchaScripts.get(siteKey);
};

const statusElement = (form) =>
	form.querySelector('[data-form-status]') ??
	document.querySelector(`[data-form-status="${CSS.escape(form.dataset.plugForm)}"]`);

const setStatus = (form, message, type) => {
	const status = statusElement(form);

	if (!status) {
		return;
	}

	status.textContent = message ?? '';
	status.dataset.type = type;

	if (!status.hasAttribute('role')) {
		status.setAttribute('role', type === 'error' ? 'alert' : 'status');
	}
};

const clearErrors = (form) => {
	form.querySelectorAll('[data-error-for]').forEach((element) => {
		element.textContent = '';
	});

	form.querySelectorAll('[aria-invalid]').forEach((field) => {
		field.removeAttribute('aria-invalid');
	});
};

const showErrors = (form, errors) => {
	let first = null;

	for (const [name, message] of Object.entries(errors)) {
		const fields = form.querySelectorAll(`[name="${CSS.escape(name)}"], [name="${CSS.escape(name)}[]"]`);
		const target = form.querySelector(`[data-error-for="${CSS.escape(name)}"]`);

		fields.forEach((field) => field.setAttribute('aria-invalid', 'true'));

		if (target) {
			target.textContent = message;
		}

		first ??= fields[0];
	}

	first?.focus();
};

/**
 * Hides the form after success. A status element inside the form
 * (and the elements around it) stays visible.
 */
const hideForm = (form) => {
	const status = statusElement(form);

	// site CSS like `.form-grid { display: grid }` beats the `hidden` attribute
	const hide = (element) => {
		element.hidden = true;
		element.style.setProperty('display', 'none', 'important');
	};

	form.dataset.success = 'true';

	if (!status || !form.contains(status)) {
		hide(form);
		return;
	}

	const hideSiblings = (element) => {
		for (const child of element.children) {
			if (child === status) {
				continue;
			}

			if (child.contains(status)) {
				hideSiblings(child);
			} else {
				hide(child);
			}
		}
	};

	hideSiblings(form);
};

const dispatch = (form, name, detail, cancelable = false) =>
	form.dispatchEvent(new CustomEvent(`plug-forms:${name}`, { bubbles: true, cancelable, detail }));

/**
 * Pages served from a cache carry a stale CSRF token: fetch a fresh one
 */
const refreshToken = async (form) => {
	const input = form.querySelector('input[name="csrf_token"]');

	if (!input) {
		return;
	}

	const response = await fetch(`${form.action}/token`, {
		credentials: 'same-origin',
		headers: { Accept: 'application/json' },
		cache: 'no-store'
	});

	if (response.ok) {
		input.value = (await response.json()).csrf ?? input.value;
	}
};

const recaptchaToken = async (form) => {
	const siteKey = form.dataset.recaptcha;
	const input = form.querySelector('input[name="_recaptcha"]');

	if (!siteKey || !input) {
		return;
	}

	const grecaptcha = await loadRecaptcha(siteKey);

	// tokens expire after two minutes, so ask for one right before sending
	input.value = await grecaptcha.execute(siteKey, { action: form.dataset.recaptchaAction });
};

const setBusy = (form, busy) => {
	form.toggleAttribute('aria-busy', busy);
	form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach((button) => {
		button.disabled = busy;
	});
};

const submit = async (event) => {
	const form = event.currentTarget;

	event.preventDefault();

	if (form.hasAttribute('aria-busy') || !dispatch(form, 'submit', { form }, true)) {
		return;
	}

	setBusy(form, true);

	let response = null;
	let data = null;

	try {
		await refreshToken(form);
		await recaptchaToken(form);

		response = await fetch(form.action, {
			method: 'POST',
			body: new FormData(form),
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		});

		data = await response.json().catch(() => null);
	} catch (error) {
		data = null;
	}

	setBusy(form, false);
	clearErrors(form);

	if (data?.ok === true) {
		if (dispatch(form, 'success', { form, data, response }, true)) {
			if (data.redirect) {
				window.location.assign(data.redirect);
				return;
			}

			form.reset();
			hideForm(form);
			setStatus(form, data.message, 'success');
		}

		return;
	}

	const message = data?.message ?? (response ? form.dataset.errorFailed : form.dataset.errorNetwork);

	showErrors(form, data?.errors ?? {});
	setStatus(form, message, 'error');
	dispatch(form, 'error', { form, data, response });
};

/**
 * Starts the given forms, or every `form[data-plug-form]` on the page
 */
export const init = (forms = document.querySelectorAll('form[data-plug-form]')) => {
	forms.forEach((form) => {
		if (form.plugForms) {
			return;
		}

		form.plugForms = true;
		form.addEventListener('submit', submit);

		// load reCAPTCHA once someone starts using the form, not on every page view
		if (form.dataset.recaptcha) {
			form.addEventListener('focusin', () => loadRecaptcha(form.dataset.recaptcha).catch(() => {}), { once: true });
		}
	});
};

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', () => init());
} else {
	init();
}
