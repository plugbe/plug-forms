# plug-forms

Lightweight, secure forms for **Kirby 6** (PHP 8.3+), by Plug Branding Agency. No Composer
dependencies: install it as a git submodule.

- One fixed route per form, `POST /forms/<name>` (language-aware: `/fr/forms/<name>`)
- Works as a **plain PHP post** (Post/Redirect/Get, errors and values shown after the redirect)
  and as an **AJAX submit** without page refresh, with the same server logic
- Protection: CSRF, honeypot, minimum fill time, origin check, rate limit per visitor,
  **reCAPTCHA v3 by pasting two keys**
- Validation with Kirby's validators, messages in nl/fr/en, overridable with `t()` keys
- Notification email from our own address, visitor as Reply-To, a fixed BCC on every email
- Submissions logged as JSON (`site/logs/forms/<form>.jsonl`), readable through the Panel API
- Groundwork for file uploads (validated and attached to the email)

## Install

```bash
git submodule add https://github.com/<owner>/plug-forms.git site/plugins/plug-forms
```

## Configure

`site/config/config.php` (the plugin's own defaults for `from`, `to` and `bcc` are in `index.php`):

```php
'plug.forms' => [
    'from' => 'noreply@example.com',  // sender of every email; set the client domain before go-live
    'to'   => 'form@example.com',     // default recipient
    // 'bcc' => '…',                  // always added as BCC; defaults to the Plug form inbox
    'recaptcha' => [
        'siteKey' => null,            // set both keys to protect every form
        'secret'  => null,
    ],
    'forms' => require __DIR__ . '/forms.php',
],
```

`site/config/forms.php`:

```php
return [
    'contact' => [
        'fields' => [
            'email'   => ['label' => 'E-mailadres', 'rules' => ['required', 'email']],
            'message' => ['label' => 'Boodschap', 'rules' => ['required'], 'maxLength' => 5000],
            'policy'  => ['label' => 'Privacy policy', 'rules' => ['required'], 'message' => 'error-policy'],
        ],
        'email'    => ['to' => 'info@example.com', 'subject' => 'Nieuw bericht'],
        'message'  => 'form-success',   // success message (translation key or text)
        // 'redirect' => 'bedankt',     // page ID of a thank-you page
    ],
];
```

### Form options

| Option | Default | |
|---|---|---|
| `fields` | `[]` | Only configured fields are processed; everything else is ignored |
| `email` | `[]` | `to`, `subject`, `replyTo` (field name, default `email`), `template`. `false` sends no email |
| `log` | `true` | Write to `site/logs/forms/<form>.jsonl` |
| `message` | `plug-forms.success` | Success message: translation key or text |
| `redirect` | `null` | Page ID of a thank-you page, used by plain and AJAX submits |
| `recaptcha` | `true` | `false` exempts this form when reCAPTCHA keys are set |
| `actions` | `[]` | Extra callables `fn (Plug\Forms\Submission $submission) => …`, e.g. a confirmation email |

### Field options

| Option | Default | |
|---|---|---|
| `type` | `text` | `file` for uploads; anything else is a text value |
| `label` | field name | Used in the email; translation key or text |
| `rules` | `[]` | Kirby validators: `'required'`, `'email'`, `'url'`, `'minLength' => 10`, … |
| `message` | per rule | One message for all rules: translation key or text |
| `messages` | `[]` | Per rule: `['required' => '…', 'email' => '…']` |
| `maxLength` | `null` | Adds a `maxLength` rule. Every value is capped at `plug.forms.maxLength` (10000) |
| `multiple` | `false` | Accept an array (checkbox groups: `name="topics[]"`) |

### Global options (`plug.forms.*`)

`from`, `fromName`, `to`, `bcc`, `recaptcha.siteKey`, `recaptcha.secret`, `recaptcha.minScore` (0.5),
`rateLimit.max` (5 successful submissions) and `rateLimit.minutes` (10), `minTime` (3 seconds),
`maxLength` (10000), `logs` (folder, default `site/logs/forms`).

## Markup

The markup stays in the project. The helper gives you the pieces:

```php
<?php $form = plugForm('contact') ?>
<form <?= $form->attr(['class' => 'contact-form']) ?>>
    <?php if ($form->succeeded()): ?>
    <p data-form-status role="status"><?= esc($form->message()) ?></p>
    <?php else: ?>
    <input name="email" type="email" value="<?= $form->old('email') ?>" required <?= $form->aria('email') ?>>
    <p id="<?= $form->errorId('email') ?>" data-error-for="email"><?= esc($form->error('email') ?? '') ?></p>

    <input type="checkbox" name="policy" <?= $form->checked('policy') ? 'checked' : '' ?> <?= $form->aria('policy') ?>>

    <?= $form->hidden() ?>
    <button type="submit">Versturen</button>
    <p data-form-status role="status" <?= $form->failed() ? 'data-type="error"' : '' ?>><?= esc($form->message() ?? '') ?></p>
    <?php endif ?>
</form>
```

| Method | |
|---|---|
| `attr(array $extra = [])` | `id`, `action`, `method`, `enctype` (uploads), data attributes for the JS |
| `hidden()` | CSRF token, honeypot, signed timestamp, page ID, reCAPTCHA field + `<noscript>` notice |
| `old($field)` / `checked($field, $value = 'on')` | Values of a failed plain submission (escaped) |
| `error($field)` / `invalid($field)` / `errors()` | Validation errors of a failed plain submission |
| `aria($field)` / `errorId($field)` | `aria-invalid` + `aria-describedby` pointing at the error element |
| `succeeded()` / `failed()` / `message()` | State after a plain submission |

`hidden()` turns off Kirby's page cache for that page. On pages served from another cache the JS
fetches a fresh CSRF token before sending (`GET /forms/<name>/token`).

## JavaScript

Load once, before `</body>`:

```php
<?= snippet('plug-forms/script') ?>
```

It starts on every `form[data-plug-form]`; nothing to import. Without it, forms still work as plain
posts, except forms protected by reCAPTCHA (they need JavaScript and say so in a `<noscript>`).

- Sends with `fetch`, marks the form `aria-busy` and disables the submit button while sending
- Errors go into `[data-error-for="<field>"]`, fields get `aria-invalid`, the first one gets focus
- Status messages go into `[data-form-status]` (inside the form, or anywhere as
  `[data-form-status="<form>"]`), with `data-type="success|error"`
- On success: follows the form's `redirect`, or resets the form, hides everything except the
  status element and shows the success message

Events on the form, with `detail: { form, data, response }`:

```js
form.addEventListener('plug-forms:success', (event) => {
    event.preventDefault(); // skip the default handling, e.g. to run a GSAP animation
    gtag?.('event', 'generate_lead');
});
// also: plug-forms:submit (cancelable) and plug-forms:error
```

The module exports `init(forms)` for forms added to the page later.

## reCAPTCHA v3

Paste both keys (from the Google reCAPTCHA admin, type v3) into `plug.forms.recaptcha`. That's
all: every form is protected, the script loads on the first interaction with a form, a token is
requested right before sending (they expire after 2 minutes) and verified on the server (score,
action and hostname). Without keys, reCAPTCHA is off, so dev sites keep working.

Google's script is loaded only on interaction, but it still contacts Google: mention it in the
privacy policy, and check whether the site's consent setup needs it gated.

## Responses

| | Plain post | AJAX (`Accept: application/json`) |
|---|---|---|
| Success | `303` to the form page (`#form-<name>`) or the `redirect` page | `200 {"ok":true,"message":…,"redirect"?:…}` |
| Validation | `303` back, errors and values in the session for one view | `422 {"ok":false,"message":…,"errors":{field: message}}` |
| Blocked | `303` back with a general message | `403` (CSRF, timing, origin, reCAPTCHA) or `429` (rate limit) |
| Server error | `303` back with a general message | `500`; with `debug` on, the message shows the cause |

Honeypot hits get a normal-looking success, but nothing is sent or logged.

## Logs and Panel API

Each submission is one JSON line in `site/logs/forms/<form>.jsonl`:
`id`, `form`, `date`, `language`, `page`, `ip`, `userAgent`, `data`, `files` (name, size, type).
The log is written before the email, so a failing mail server never loses a submission.

For logged-in Panel users:

- `GET /api/plug-forms/forms` — `[{ name, count }]`
- `GET /api/plug-forms/forms/<form>/submissions?page=1&limit=100` — newest first

## File uploads (groundwork)

```php
'cv' => [
    'type'     => 'file',
    'rules'    => ['required'],
    'accept'   => ['pdf'],          // extensions; the detected MIME type must match
    'maxSize'  => 5 * 1024 * 1024,  // bytes
    'maxFiles' => 1,                // use name="cv[]" + multiple for more
],
```

`attr()` adds `enctype="multipart/form-data"` automatically. Valid files are attached to the
email under a safe name and are not stored; the log keeps name, size and type. Storing files
(e.g. in a protected folder or as page files) is the next step when a project needs it.

## Hooks

`plug-forms.submit:after` with `$submission`, after a successful submission.
