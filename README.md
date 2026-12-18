# plug-forms

Lightweight, secure forms for **Kirby 6** by Plug Branding Agency.

plug-forms replaces Uniform and uniform-recaptcha in Plug projects. It handles everything
between "the visitor presses send" and "the client gets an email": spam protection,
validation, the notification email, a log of every submission, and the response, both for
plain PHP posts and for AJAX submits without a page refresh. The form's HTML stays in the
project, so every design is possible.

- **No dependencies.** Pure PHP on top of Kirby; install as a git submodule, no Composer.
- **One route per form**: `POST /forms/<name>`, language-aware (`/fr/forms/<name>`).
- **Works with and without JavaScript**, with the same server logic for both.
- **Protection built in**: CSRF, honeypot, minimum fill time, origin check, rate limit,
  and **reCAPTCHA v3 by pasting two keys**.
- **Validation** with Kirby's validators; messages in Dutch, French and English.
- **Email** from our own address with the visitor as Reply-To, plus a fixed BCC on every email.
- **JSON log** of every submission, readable in the Panel through an API.
- **File uploads**: groundwork ready (validation and email attachments).

> Agents and developers building a form: read [AGENT.md](AGENT.md) first. It is the
> step-by-step guideline and checklist; this README is the reference.

---

## Contents

1. [Requirements](#requirements)
2. [Installation](#installation)
3. [Quick start: a contact form in five steps](#quick-start-a-contact-form-in-five-steps)
4. [How it works](#how-it-works)
5. [Configuration reference](#configuration-reference)
6. [Template helper reference](#template-helper-reference)
7. [JavaScript](#javascript)
8. [reCAPTCHA v3](#recaptcha-v3)
9. [Security model](#security-model)
10. [Email](#email)
11. [Logs and the Panel API](#logs-and-the-panel-api)
12. [File uploads](#file-uploads)
13. [Recipes](#recipes)
14. [Styling](#styling)
15. [Responses](#responses)
16. [Translations](#translations)
17. [Hooks and custom actions](#hooks-and-custom-actions)
18. [Testing a form](#testing-a-form)
19. [Troubleshooting](#troubleshooting)
20. [Migrating from Uniform](#migrating-from-uniform)
21. [Developing the plugin](#developing-the-plugin)

---

## Requirements

- Kirby 6
- PHP 8.3 or newer
- A working mail setup in Kirby (SMTP via the `email.transport` option, or PHP `mail()`)

## Installation

As a git submodule (the usual way in Plug projects):

```bash
git submodule add https://github.com/<owner>/plug-forms.git site/plugins/plug-forms
```

On a fresh clone of a project: `git submodule update --init`.

Then load the JS module once, before `</body>` (for Plug starterkits: in
`site/snippets/plugins/scripts.php`):

```php
<?= snippet('plug-forms/script') ?>
```

Composer also works (`"type": "kirby-plugin"`, installs to `site/plugins/plug-forms`), but is
not needed.

## Quick start: a contact form in five steps

**1. Define the form** in `site/config/forms.php`:

```php
<?php

return [
    'contact' => [
        'fields' => [
            'name'    => ['label' => 'Naam'],
            'email'   => ['label' => 'E-mailadres', 'rules' => ['required', 'email']],
            'message' => ['label' => 'Boodschap', 'rules' => ['required'], 'maxLength' => 5000],
            'policy'  => ['label' => 'Privacy policy', 'rules' => ['required']],
        ],
        'email' => [
            'subject' => 'Nieuw bericht via het contactformulier',
        ],
    ],
];
```

**2. Register the forms** in `site/config/config.php`:

```php
'plug.forms' => [
    'from'  => 'noreply@example.com',   // our own sending address for this site
    'to'    => 'info@example.com',      // the client's inbox
    'forms' => require __DIR__ . '/forms.php',
],
```

**3. Write the markup** in a snippet, e.g. `site/snippets/forms/form-contact.php`:

```php
<?php $form = plugForm('contact') ?>
<form <?= $form->attr(['class' => 'contact-form']) ?>>
    <?php if ($form->succeeded()): ?>
        <p class="form-status" data-form-status role="status"><?= esc($form->message()) ?></p>
    <?php else: ?>
        <label for="contact-email"><?= t('e-mailadres') ?></label>
        <input id="contact-email" name="email" type="email" autocomplete="email"
               value="<?= $form->old('email') ?>" required <?= $form->aria('email') ?>>
        <p class="error-text" id="<?= $form->errorId('email') ?>" data-error-for="email"><?= esc($form->error('email') ?? '') ?></p>

        <!-- … the other fields, same pattern … -->

        <?= $form->hidden() ?>
        <button type="submit"><?= t('versturen') ?></button>
        <p class="form-status" data-form-status role="status" <?= $form->failed() ? 'data-type="error"' : '' ?>><?= esc($form->message() ?? '') ?></p>
    <?php endif ?>
</form>
```

**4. Place it** in a template: `<?= snippet('forms/form-contact') ?>`.

**5. Test it**: send it empty, with a wrong email address, and correctly; with and without
JavaScript. See [Testing a form](#testing-a-form).

That's it: no route, no controller, no JS to write.

## How it works

```
 browser                                   server (POST /forms/<name>)
 ───────                                   ───────────────────────────
 <form data-plug-form>                     1. find the form definition        → 404
   plain submit ──────────────┐            2. guards: origin, CSRF, honeypot,
   or forms.js (fetch + JSON) ─┼──────────▶    fill time, reCAPTCHA, rate limit → 403/429
                               │            3. clean input (configured fields only)
                               │            4. validate                        → 422
                               │            5. write the JSON log
                               │            6. send the notification email
                               │            7. run custom actions + hook
                               │            8. respond
   ◀── JSON (AJAX) ────────────┤               AJAX:  JSON with ok/message/errors/redirect
   ◀── 303 redirect (plain) ───┘               plain: 303 redirect, state flashed in the session
```

- **AJAX or plain** is decided by the request: the JS module sends `Accept: application/json`.
- **Plain posts** use Post/Redirect/Get: the server redirects back to the form page (or the
  thank-you page), so refreshing never resends the form. Errors, typed values and the status
  message are kept in the session for exactly one page view, and the template helper reads them.
- **The log is written before the email**, so a failing mail server never loses a submission.
- **Errors never leak a page render**: Kirby's language router turns exceptions into a normal
  page response, which JS would read as success. The handler catches everything itself and
  answers with a 500 (with the real cause when `debug` is on).

## Configuration reference

All options live under `plug.forms` in `site/config/config.php`.

### Global options

| Option | Default | Description |
|---|---|---|
| `from` | Plug helpdesk address | Sender of every notification email. **Set our own address on the client's domain before go-live** (SPF/DMARC). |
| `fromName` | `null` | Display name of the sender |
| `to` | Plug form inbox | Default recipient when a form sets no `email.to` |
| `bcc` | Plug form inbox | Added as BCC to **every** notification email; a string or a list. Skipped for an address that already is a recipient. |
| `recaptcha.siteKey` | `null` | reCAPTCHA v3 site key (public) |
| `recaptcha.secret` | `null` | reCAPTCHA v3 secret key (server). Both keys set = every form protected. |
| `recaptcha.minScore` | `0.5` | Minimum score (0.0 bot – 1.0 human) |
| `rateLimit.max` | `5` | Successful submissions per visitor and form within the window. `0` disables it. |
| `rateLimit.minutes` | `10` | Length of the window |
| `minTime` | `3` | Minimum seconds between rendering and sending a form. `0` disables it. |
| `maxLength` | `10000` | Hard cap for every text value (longer values are cut) |
| `logs` | `site/logs/forms` | Folder of the JSON logs |
| `forms` | `[]` | The form definitions, keyed by form name |

The defaults for `from`, `to` and `bcc` are in the plugin's `index.php`.

### Form options

Keyed by form name. The name is used in the URL (`/forms/<name>`), the log file name and the
HTML id (`form-<name>`): use lowercase letters, numbers and dashes.

| Option | Default | Description |
|---|---|---|
| `fields` | `[]` | The fields (below). **Only configured fields are processed**; anything else in the request is ignored. |
| `email` | `[]` | Notification email (below). `false` sends no email. |
| `log` | `true` | Write submissions to `<logs>/<form>.jsonl` |
| `message` | `plug-forms.success` | Success message: a translation key or plain text |
| `redirect` | `null` | Page ID of a thank-you page (`'bedankt'`, `'contact/bedankt'`). Used by plain and AJAX submits, in the visitor's language. |
| `recaptcha` | `true` | `false` exempts this form while reCAPTCHA keys are set |
| `actions` | `[]` | Extra callables run after the email: `fn (Plug\Forms\Submission $submission) => …` |

### `email` options

| Option | Default | Description |
|---|---|---|
| `to` | global `to` | Recipient: a string or a list |
| `subject` | `plug-forms.email.subject` | Translation key or text; `{site}` and `{form}` are replaced |
| `replyTo` | `'email'` | Name of the field whose value becomes Reply-To (only if it is a valid address). `null` for none. |
| `template` | `'plug-forms'` | Email template name: `site/templates/emails/<name>.html.php` and `.text.php` |

### Field options

| Option | Default | Description |
|---|---|---|
| `type` | `'text'` | `'file'` for uploads. Any other value (`textarea`, `checkbox`, `select`…) is documentation only; all are text values. |
| `label` | field name | Label in the notification email: translation key or text |
| `rules` | `[]` | Kirby validators, in order: `'required'`, `'email'`, `'url'`, `'num'`, `'minLength' => 10`, `'in' => [['a', 'b']]`, … |
| `message` | per rule | One message for every rule of this field: translation key or text |
| `messages` | `[]` | A message per rule: `['required' => 'error-email-required', 'email' => 'error-email']` |
| `maxLength` | `null` | Shortcut for a `maxLength` rule (with an error message) |
| `multiple` | `false` | Accept a list of values (checkbox groups, multi-selects with `name="field[]"`) |

Field names can be listed without options: `'fields' => ['name', 'email' => [...]]`.

Rules behave like Kirby's `invalid()`: `required` fails for an empty value; all other rules are
skipped while an optional field is empty. The first failing rule gives the field its message.
`{value}` in a message is replaced by the rule's option (e.g. the length of `maxLength`).

File field options are listed under [File uploads](#file-uploads).

## Template helper reference

`plugForm('<name>')` returns a `Plug\Forms\Form` for that form. Calling it several times in one
request returns the same object.

| Method | Returns | Description |
|---|---|---|
| `attr(array $extra = [])` | string | All `<form>` attributes: `id="form-<name>"`, `action`, `method="post"`, `enctype` (when a field takes files), `data-plug-form`, reCAPTCHA data, JS messages. `$extra` adds or overrides (`['class' => '…']`). |
| `action()` | string | The language-aware route URL |
| `hidden()` | string | The hidden fields: CSRF token, honeypot, signed timestamp, page ID; with reCAPTCHA also the token field and a `<noscript>` notice. **Required in every form.** Also turns off Kirby's page cache for the page. |
| `old($field, $default = '')` | string | The value sent with a failed plain submission, HTML-escaped (safe in attributes and `<textarea>`) |
| `checked($field, $value = 'on')` | bool | Whether a checkbox, radio or `<option>` value was sent with a failed plain submission |
| `error($field)` | ?string | The field's error message after a failed plain submission (not escaped: wrap in `esc()`) |
| `invalid($field)` | bool | Whether the field has an error |
| `errors()` | array | All errors |
| `aria($field)` | string | `aria-invalid="true"` (when invalid) and `aria-describedby` pointing at `errorId($field)` |
| `errorId($field)` | string | The id to put on the field's error element |
| `succeeded()` | bool | A plain submission just succeeded (show the thank-you state) |
| `failed()` | bool | A plain submission just failed (validation or a guard) |
| `message()` | ?string | The success or general error message of a plain submission |
| `recaptcha()` | bool | Whether reCAPTCHA protects this form |
| `name()` | string | The form name |

The plain-submission state (`old`, `error`, `succeeded`, …) exists for **one page view** after
the redirect. With JavaScript, the JS module fills the same elements instead.

### Markup contract

The JS module and the server state meet in these hooks; keep them in every form:

| Hook | Where | Purpose |
|---|---|---|
| `<form <?= $form->attr() ?>>` | form tag | id, action, method, `data-plug-form` (the JS starts on it) |
| `<?= $form->hidden() ?>` | inside the form | security fields |
| `name="<field>"` | each input | must equal the configured field name (`name="<field>[]"` for `multiple`) |
| `data-error-for="<field>"` + `id="<?= $form->errorId('<field>') ?>"` | one element per field | receives the field's error |
| `<?= $form->aria('<field>') ?>` | each input | accessible error state |
| `data-form-status` + `role="status"` | one element, inside the form (or anywhere as `data-form-status="<name>"`) | success and general messages |

## JavaScript

`snippet('plug-forms/script')` loads `assets/forms.js` as an ES module (no build step; the media
URL changes whenever the file changes). It starts on every `form[data-plug-form]`.

**On submit** it:

1. fires `plug-forms:submit` (cancelable),
2. marks the form `aria-busy` and disables its submit buttons (no double sends),
3. fetches a fresh CSRF token (pages served from a cache carry a stale one),
4. gets a reCAPTCHA token right before sending (when the form is protected),
5. posts the form as `FormData` with `Accept: application/json`,
6. clears old errors, then:
   - **success**: fires `plug-forms:success` (cancelable). Unless cancelled: follows `redirect`
     if the form has a thank-you page, otherwise resets the form, hides everything in it except
     the status element and shows the success message.
   - **error**: puts each message into `[data-error-for]`, sets `aria-invalid` on the fields,
     focuses the first invalid field, shows the general message in the status element with
     `data-type="error"`, and fires `plug-forms:error`.

Network errors and non-JSON responses show a translated general message (from the form's
`data-error-network` / `data-error-failed` attributes).

**Events** bubble from the form; `event.detail` is `{ form, data, response }`:

```js
document.addEventListener('plug-forms:success', (event) => {
    const { form, data } = event.detail;

    if (form.dataset.plugForm === 'contact') {
        event.preventDefault();                 // take over the success handling
        gsap.to(form, { autoAlpha: 0, onComplete: () => form.replaceWith(thanksElement) });
    }
});

document.addEventListener('plug-forms:error', (event) => console.warn(event.detail.data));
```

**Forms added later** (modals, AJAX-loaded content): import and call `init`:

```js
import { init } from '/media/plugins/plug/forms/…/forms.js'; // or pass the URL from PHP
init(document.querySelectorAll('.modal form[data-plug-form]'));
```

`init()` skips forms it already started, so calling it twice is safe.

**Native validation** (`required`, `type="email"`, `maxlength`) runs first in the browser, as
usual. The server always validates again; the browser checks are only a convenience. Add
`novalidate` to the form to rely on the server messages only (consistent styling and wording).

## reCAPTCHA v3

1. Create keys in the [Google reCAPTCHA admin](https://www.google.com/recaptcha/admin):
   type **score based (v3)**, with the site's domains (production and dev).
2. Paste them into the config:

   ```php
   'plug.forms' => [
       'recaptcha' => [
           'siteKey' => '6Lc…',   // public
           'secret'  => '6Lc…',   // server only
       ],
   ],
   ```

That's all. With both keys set:

- every form is protected (exempt one with `'recaptcha' => false`),
- the Google script loads on the **first interaction** with a form, not on every page view,
- a token is requested **right before sending** (tokens expire after two minutes),
- the server verifies it with Google: success, score ≥ `minScore`, the expected action
  (`plug_forms_<name>`) and the hostname,
- protected forms **need JavaScript**: a plain post is refused with "please enable JavaScript",
  and `hidden()` prints a `<noscript>` notice.

Without keys reCAPTCHA is off, so dev sites without keys keep working. Keep keys out of git
when the repository is public; follow the project's rule for where keys live.

**Privacy:** the script still contacts Google once the visitor uses the form. Mention it in the
privacy policy and check whether the site's consent setup requires gating it. reCAPTCHA v2 is
not supported (being phased out in 2027).

## Security model

| Threat | Protection |
|---|---|
| Cross-site request forgery | Kirby CSRF token in the session (`csrf_token` field), plus a same-origin check on the `Origin` header |
| Simple bots filling every field | Honeypot field `website`, hidden off-screen. A hit gets a fake success: nothing is sent or logged, so bots don't adapt. |
| Bots posting instantly | Signed render timestamp (`_t`): HMAC with the session's CSRF token, so it can't be forged; submissions faster than `minTime` are refused |
| Smarter bots | reCAPTCHA v3 score check (when keys are set) |
| Flooding / mail bombing | Rate limit per visitor and form (hashed IP in Kirby's cache) |
| Mass assignment / unexpected input | Only configured fields are read; control characters stripped; values trimmed and capped |
| Email header injection | Reply-To only from a value that passes `V::email`; the sender is never visitor input |
| Spoofed sender / spam folder | Always sent **from our own address**; the visitor is Reply-To (SPF/DMARC pass) |
| HTML/script injection in emails and pages | Everything escaped in the email templates and in `old()` |
| Open redirects | The return page is a page ID resolved by Kirby; the thank-you page is a page ID from config |
| Dangerous uploads | Extension allow-list, detected MIME type must match the extension, size and count limits, `is_uploaded_file`, safe file names, files not stored |
| Leaking errors | Generic messages in production; the real cause only with `debug` on |
| Stale tokens on cached pages | `hidden()` disables Kirby's page cache; the JS refreshes the CSRF token before sending |

What it does **not** do: store uploads, encrypt logs, or expire old log entries. Logs are in
`site/logs`, which Kirby's `.htaccess` keeps out of the web root; make sure the server setup
blocks `site/` too (nginx needs its own rule).

## Email

Every successful submission sends one notification email (unless `'email' => false`):

- **From**: `plug.forms.from` (our own address on the client's domain).
- **To**: the form's `email.to`, otherwise `plug.forms.to`.
- **BCC**: `plug.forms.bcc`, on every form. Not repeated for an address that already is a
  recipient. BCC is sent in the SMTP envelope only, never as a visible header.
- **Reply-To**: the value of the `email.replyTo` field (default `email`), if valid.
- **Subject**: `email.subject` (translation key or text, `{site}` and `{form}` replaced).
- **Body**: HTML and plain text from the `plug-forms` template: an intro line, then every
  configured field as label + value, then date and source page.

### Custom email template

Copy the plugin's templates into the site and point the form at them:

```
site/templates/emails/contact.html.php
site/templates/emails/contact.text.php
```

```php
'email' => ['template' => 'contact'],
```

Variables in the template:

| Variable | Type | |
|---|---|---|
| `$fields` | `array<string, string>` | Label => display value, for every configured field |
| `$submission` | `Plug\Forms\Submission` | `->get('field')`, `->data`, `->files`, `->date`, `->page`, `->language`, `->ip` |
| `$siteTitle` | string | The site title |

Always escape with `esc()` in HTML templates. Don't name a variable `site`, `slot` or `slots`:
Kirby 6 passes its own globals and reserves those names in templates.

## Logs and the Panel API

Every submission is one JSON object per line ([JSON Lines](https://jsonlines.org)) in
`site/logs/forms/<form>.jsonl`:

```json
{"id":"0744bfca-…","form":"contact","date":"2026-12-18T09:52:54+00:00","language":"nl","page":"contact","ip":"203.0.113.7","userAgent":"Mozilla/5.0 …","data":{"email":"…","message":"…"},"files":{"cv":[{"name":"cv.pdf","size":48211,"type":"application/pdf"}]}}
```

Appending needs no read of the file, and a broken line never affects the others. Logs are
kept indefinitely; clean them up by hand if a client asks.

**Panel API** (for plug-panelforms), for users with Panel access:

| Request | Response |
|---|---|
| `GET /api/plug-forms/forms` | `[{ "name": "contact", "count": 12 }]`: configured forms and forms with a log |
| `GET /api/plug-forms/forms/<form>/submissions?page=1&limit=100` | `{ form, total, page, limit, fields, data: [...] }`, newest first, `limit` max 500. `fields`: field names → labels in config order (0.2+; `[]` for a form that is no longer configured) |

In PHP: `Plug\Forms\Log::read('contact')` returns the same entries.

## File uploads

Groundwork: uploads are validated and attached to the notification email. They are **not
stored**; the log keeps name, size and type only.

```php
'fields' => [
    'cv' => [
        'type'     => 'file',
        'label'    => 'CV',
        'rules'    => ['required'],
        'accept'   => ['pdf', 'docx'],      // extensions; default pdf, jpg, jpeg, png
        'maxSize'  => 5 * 1024 * 1024,      // bytes; default 5 MB
        'maxFiles' => 1,                    // default 1
    ],
],
```

```php
<input type="file" name="cv" accept=".pdf,.docx" <?= $form->aria('cv') ?>>
<p id="<?= $form->errorId('cv') ?>" data-error-for="cv"></p>
```

- `attr()` adds `enctype="multipart/form-data"` automatically.
- For several files: `name="cv[]" multiple` and a higher `maxFiles`.
- A file must have an allowed extension **and** a detected MIME type that matches it (a PHP
  file renamed to `.pdf` is refused).
- Files are attached under a safe name (`My CV (final).pdf` → `my-cv-final.pdf`); temporary
  copies are removed after sending.
- Mind the server limits: PHP's `upload_max_filesize` and `post_max_size`, and the mail
  server's maximum message size (attachments grow by about a third when encoded).
- A file input can't be refilled after a failed plain submission (browsers don't allow it).

**Next step when a project needs stored files**: write them in a custom action, e.g. as page
files of a protected page with `File::create()`, or into a folder outside the web root.

## Recipes

### Thank-you page

```php
'contact' => [
    // …
    'redirect' => 'contact/bedankt',
],
```

Plain and AJAX submits both go there, in the visitor's language. Good for conversion tracking:
track a page view of the thank-you page.

### Newsletter sign-up (one field, no email to the client)

```php
'newsletter' => [
    'fields'  => ['email' => ['rules' => ['required', 'email'], 'message' => 'error-email']],
    'email'   => false,
    'message' => 'newsletter-success',
    'actions' => [
        fn ($submission) => /* call the mailing-list API here */ null,
    ],
],
```

### Checkbox group and select

```php
'topics'  => ['label' => 'Onderwerpen', 'multiple' => true, 'rules' => ['required']],
'service' => ['label' => 'Dienst', 'rules' => ['required', 'in' => [['web', 'branding', 'print']]]],
```

```php
<?php foreach (['web', 'branding', 'print'] as $topic): ?>
<label>
    <input type="checkbox" name="topics[]" value="<?= $topic ?>" <?= $form->checked('topics', $topic) ? 'checked' : '' ?>>
    <?= t('topic-' . $topic) ?>
</label>
<?php endforeach ?>

<select name="service" <?= $form->aria('service') ?>>
    <?php foreach (['web', 'branding', 'print'] as $service): ?>
    <option value="<?= $service ?>" <?= $form->checked('service', $service) ? 'selected' : '' ?>><?= t('service-' . $service) ?></option>
    <?php endforeach ?>
</select>
```

Always restrict a select or radio group with an `in` rule: the browser doesn't stop a visitor
from sending another value.

### Recipient chosen by the visitor (department select)

Never put an email address in the HTML. Map a value to an address in a custom action, or give
each department its own form. With one form: send no default email and mail from an action:

```php
'department' => ['rules' => ['required', 'in' => [['sales', 'support']]]],
// …
'email'   => false,
'actions' => [
    function ($submission) {
        $to = ['sales' => 'sales@example.com', 'support' => 'support@example.com'][$submission->get('department')];
        kirby()->email([
            'template' => 'plug-forms',
            'from'     => option('plug.forms.from'),
            'to'       => $to,
            'bcc'      => option('plug.forms.bcc'),
            'replyTo'  => $submission->get('email'),
            'subject'  => 'Nieuw bericht',
            'data'     => ['submission' => $submission, 'fields' => $submission->labelled(), 'siteTitle' => site()->title()->value()],
        ]);
    },
],
```

### Confirmation email to the visitor

Off by default. Add it as an action on the forms that need it:

```php
'actions' => [
    fn ($submission) => kirby()->email([
        'template' => 'contact-confirmation',   // site/templates/emails/contact-confirmation.{html,text}.php
        'from'     => option('plug.forms.from'),
        'to'       => $submission->get('email'),
        'subject'  => t('confirmation-subject'),
        'data'     => ['submission' => $submission],
    ]),
],
```

The address was validated with the `email` rule, so it is safe to send to. Keep the content
fixed: never echo the visitor's message back (otherwise the form can be used to send spam
through the site).

### Two forms on one page

Each form name gets its own id (`form-contact`, `form-newsletter`) and its own state. Use each
form **once** per page: the same form twice would produce duplicate ids.

### A form in a block

Render it from the block snippet as usual. The action is the fixed route, so the block works
on any page; the return page comes from the hidden page ID.

### GA4 conversion

```js
document.addEventListener('plug-forms:success', (event) => {
    window.gtag?.('event', 'generate_lead', { form_name: event.detail.form.dataset.plugForm });
});
```

Tracking itself stays consent-gated as usual; `gtag` is only defined after consent.

## Styling

plug-forms ships no CSS apart from the inline style that hides the honeypot. Useful hooks:

```scss
form[data-plug-form] {
    // a field with an error
    [aria-invalid="true"] { border-color: crimson; }

    // its group, via :has()
    .form-group:has([aria-invalid="true"]) { color: crimson; }

    // the status message
    [data-form-status]:empty { display: none; }
    [data-form-status][data-type="error"] { color: crimson; }

    // while sending
    &[aria-busy] button[type="submit"] { opacity: .5; cursor: progress; }
}
```

After a JS success, hidden elements get `display: none !important` (the `hidden` attribute alone
loses against rules like `.form-grid { display: grid }`). The form gets `data-success="true"`
in both modes.

## Responses

| Outcome | Plain post | AJAX (`Accept: application/json`) |
|---|---|---|
| Success | `303` to the form page (`#form-<name>`), or to the thank-you page | `200 {"ok":true,"message":"…","redirect"?:"…"}` |
| Validation error | `303` back; errors and values in the session for one view | `422 {"ok":false,"message":"…","errors":{"field":"message"}}` |
| CSRF, fill time, origin, reCAPTCHA | `303` back with a general message | `403 {"ok":false,"message":"…"}` |
| Rate limit | `303` back with a general message | `429 {"ok":false,"message":"…"}` |
| Server error (e.g. mail) | `303` back with a general message | `500 {"ok":false,"message":"…"}` (the cause with `debug` on) |
| Unknown form | `404` | `404` |
| Honeypot hit | like success | like success |

`GET /forms/<name>/token` returns `{"csrf":"…"}` (used by the JS).

## Translations

All built-in messages exist in `nl`, `fr` and `en` (`translations/*.php`), keys prefixed
`plug-forms.`. Override any of them in `site/languages/<code>.php`:

```php
'translations' => [
    'plug-forms.success' => 'Bedankt! We nemen snel contact op.',
],
```

Field and form messages accept either a translation key or plain text. A key that doesn't
exist is shown as text, so **add every key you use to every language file**.

| Key | Used for |
|---|---|
| `plug-forms.success` | default success message |
| `plug-forms.error.invalid` | general message on validation errors |
| `plug-forms.error.required` / `.email` / `.url` / `.minLength` / `.maxLength` / `.accepted` / `.in` | default rule messages |
| `plug-forms.error.expired` | CSRF or timestamp invalid (old tab, new session) |
| `plug-forms.error.tooFast` | sent faster than `minTime` |
| `plug-forms.error.blocked` | foreign origin |
| `plug-forms.error.recaptcha` / `.javascript` | reCAPTCHA failed / plain post to a protected form |
| `plug-forms.error.rateLimit` | too many submissions |
| `plug-forms.error.failed` / `.network` | server error / no connection (JS) |
| `plug-forms.error.file.*` | `count`, `size`, `type`, `upload` |
| `plug-forms.email.subject` / `.intro` | notification email |

## Hooks and custom actions

**Actions** (per form) run after the log and the email, in order, and receive the
`Plug\Forms\Submission`. An exception in an action makes the response a 500, but the log and
the email already happened.

**Hook** (global), after every successful submission:

```php
'hooks' => [
    'plug-forms.submit:after' => function ($submission) {
        // $submission->form->name, $submission->data, …
    },
],
```

`Plug\Forms\Submission` offers: `get($field)`, `labelled()`, `toArray()`, and the read-only
properties `id`, `date`, `data`, `files`, `ip`, `userAgent`, `language`, `page`, `form`.

## Testing a form

Never test by sending real client emails: use a local SMTP catcher. The plugin ships one:

```bash
php site/plugins/plug-forms/dev/smtp-sink.php /tmp/plug-forms-mail   # listens on 127.0.0.1:2525
```

and a host-specific config, e.g. `site/config/config.localhost.php` (not committed):

```php
return ['email' => ['transport' => ['type' => 'smtp', 'host' => '127.0.0.1', 'port' => 2525, 'security' => false, 'auth' => false]]];
```

Then check, with and without JavaScript (disable JS in the browser, or use `curl`):

1. Empty submit → every required field shows its message; nothing sent.
2. Invalid values (wrong email, too long) → the right message per field.
3. Valid submit → success state (or thank-you page); one email in the catcher with the right
   recipient, BCC, Reply-To and subject; one new line in `site/logs/forms/<form>.jsonl`.
4. Plain post with an error → values kept, errors shown, gone again after a refresh.
5. Every language: messages translated, redirect stays in the language.
6. With reCAPTCHA keys: works with JS; refused with a clear message without JS.

`dev/submit.sh` scripts these checks with `curl`; see [AGENT.md](AGENT.md#verification).
Clean up the test log lines and the temporary config afterwards, and clear the rate limit with
`rm -rf site/cache/*/plug` if you hit it while testing.

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| "Het formulier is verlopen" on every submit | The session cookie isn't sent or kept: check the domain/HTTPS setup and that nothing strips cookies. With JS, the token is refreshed automatically. |
| "Het formulier werd te snel verzonden" | Sent within `minTime` seconds of the page render (autofill + instant click, or a test script). Lower `minTime` only if real users hit it. |
| JS shows success but nothing arrives | Check the log file: if the line is there, the email failed silently at the mail server. Check spam, the SMTP setup and that `from` is allowed to send for the domain. |
| 500 "Er ging iets mis" | Turn on `debug` on dev: the JSON message then contains the cause (usually the mail transport). |
| Error messages don't appear | The element needs `data-error-for="<field>"` with the exact field name, inside the form. |
| Fields stay visible after success | The status element must be inside the form, or the whole form is hidden. Check for CSS with `!important` on the fields. |
| reCAPTCHA always fails | The domain isn't registered for the keys; or v2 keys were used (v3 needed); or `minScore` too high. |
| A field value is missing in the email | The field isn't configured under `fields`; only configured fields are processed. |
| Translation key shown as text | The key doesn't exist in that language file. |
| 404 on submit | The form name in `plugForm()` and in the config differ, or the config isn't loaded. |
| Rate-limited while testing | `rm -rf site/cache/*/plug`, or set `rateLimit.max` to `0` in a local config. |

## Migrating from Uniform

| Uniform | plug-forms |
|---|---|
| `new \Uniform\Form([...rules])` in a route closure | Field definitions in `site/config/forms.php` |
| Own `POST` route in `routes.php` | None: `/forms/<name>` is built in. Remove the old route. |
| `action="<?= $page->url() ?>"` | `<form <?= $form->attr() ?>>` |
| `csrf_field()`, `honeypot_field()` | `<?= $form->hidden() ?>` |
| `->guard()` (honeypot), uniform-recaptcha guard | Built in; reCAPTCHA by two config keys |
| `->emailAction(['from' => get('email')])` | `email` option; sender is always our own address, visitor is Reply-To |
| `->logAction()` text log + `.html` maillog | JSON log in `site/logs/forms/<form>.jsonl` |
| `Response::json($form->errors(), 400)` | `422` with `{ok, message, errors}` |
| Own XHR submit script | `snippet('plug-forms/script')` |
| `.error` classes set by JS | `aria-invalid="true"` (style `[aria-invalid="true"]`) |

Steps: remove the Uniform submodules and their route, define the forms, rewrite the form
snippet with the helper, swap the JS, update the error styles, remove the old `.log`/`.html`
logs (plug-panelforms reads the new API), and test as above.

## Developing the plugin

- **Kirby 6 only**, PHP 8.3+, **no dependencies**. Keep it that way: it must keep working as a
  plain submodule.
- The plugin is shared across projects: changes stay **backwards compatible** within a major
  version. Bump the version in `index.php` and `composer.json`, add a `CHANGELOG.md` entry,
  tag the release (`v0.2.0`), and let projects pin the submodule to a tag.
- Structure:

  | Path | |
  |---|---|
  | `index.php` | plugin registration, default options, routes, autoloader, `plugForm()` |
  | `src/Definition.php` | a form's config with defaults applied |
  | `src/Handler.php` | the route: guards → submission → validation → log → email → actions → response |
  | `src/Guard.php` | origin, CSRF, honeypot, fill time, reCAPTCHA, rate limit |
  | `src/Submission.php` | cleaned input and request metadata |
  | `src/Validator.php` / `src/Messages.php` | rules and message resolution |
  | `src/Mailer.php` / `src/Log.php` / `src/Uploads.php` | the actions |
  | `src/Form.php` | the template helper |
  | `src/Api.php` | Panel API |
  | `src/Recaptcha.php` / `src/Result.php` | reCAPTCHA verification, the response object |
  | `snippets/`, `templates/emails/`, `translations/`, `assets/forms.js` | front-end parts |
  | `dev/` | local test tools (SMTP catcher, submit script) |

- Read [AGENT.md](AGENT.md) for the rules agents follow when changing the plugin.

## License

MIT, see [LICENSE](LICENSE).
