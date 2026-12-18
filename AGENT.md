# AGENT.md — plug-forms

Instructions for AI coding agents (and developers) who **build forms with plug-forms** in a
Plug Kirby project, or who **change the plugin itself**. `CLAUDE.md` only contains
`@AGENT.md`. The reference for every option and method is [README.md](README.md); read the
section you need on demand instead of guessing.

Part 1 is for building forms in a project. Part 2 is for changing the plugin.

---

# Part 1 — Building a form in a project

## Golden rules

1. **Never write your own form route, controller or submit script.** Every form posts to
   the built-in `POST /forms/<name>` through `<form <?= $form->attr() ?>>`. Never use
   `$page->url()` or a hard-coded URL as `action`.
2. **Every form contains `<?= $form->hidden() ?>`.** Without it CSRF, the honeypot and the
   fill-time check fail and every submission is refused.
3. **The config is the source of truth.** A field exists only if it is configured in
   `site/config/forms.php`; anything else the browser sends is ignored. Field `name`
   attributes must match the config exactly (`name="topics[]"` for `multiple` fields).
4. **The server validates; the browser only helps.** Native attributes (`required`,
   `type="email"`, `maxlength`) are fine as a convenience, but every rule must also be in
   the config. Never rely on JS or HTML for validation or security.
5. **The sender is never the visitor.** `from` is always our own address; the visitor goes
   in Reply-To (the default). Never set `from` to a field value.
6. **Never invent** email addresses, reCAPTCHA keys, recipients, page IDs or translation keys.
   Recipients and keys come from the person or the project; if missing, stop and ask.
7. **Don't change existing validation rules, recipients, BCC or reCAPTCHA settings** unless
   asked. Report what looks wrong instead.
8. **Every user-facing string is translated** in every language of the site
   (`site/languages/*.php`), or uses a built-in `plug-forms.*` key.
9. **Never test with real recipients.** Use the local SMTP catcher (see Verification).
10. **Never log, print or commit** submission contents, tokens or keys in chat, commit
    messages or debug output.

## Before you start

Find out, and ask the person for anything you can't find:

| Question | Where to look |
|---|---|
| Is plug-forms installed and which version? | `site/plugins/plug-forms/index.php` (`version:`), `.gitmodules` |
| Which forms exist already? | `site/config/forms.php`, `plug.forms` in `site/config/config.php` |
| Where does the form's markup live? | `site/snippets/forms/`, block snippets, templates |
| Which languages? | `site/languages/*.php` |
| Who receives the email? | The person/brief. Default is `plug.forms.to`; never guess a client address. |
| Success: message on the page or a thank-you page? | The person/brief. Default: message on the page. |
| Is reCAPTCHA set up? | `plug.forms.recaptcha` keys in the config |
| Are uploads needed? | The brief. Read README → File uploads first. |
| Existing styles for fields and errors? | `assets/sass/components/_forms.scss` (or the project's equivalent) |

## Workflow: adding a new form

A new form touches these places, in this order:

1. **Definition** — `site/config/forms.php`: a new key (the form name: lowercase, dashes),
   with `fields`, `email`, `message`, and `redirect` if there is a thank-you page.
2. **Translations** — every message key you use, in **every** `site/languages/*.php`.
   Reuse existing keys (`error-email`, `form-success`, …) when the wording fits.
3. **Markup** — a snippet (e.g. `site/snippets/forms/form-<name>.php`) following the
   [markup template](#markup-template) below.
4. **Placement** — render the snippet from the template or block that needs it.
5. **Styles** — reuse the existing form styles; add only what is new, under the project's CSS
   conventions. Error state is `[aria-invalid="true"]`, status is `[data-form-status]`.
6. **Thank-you page** (only if requested) — must exist as a page; use its page ID as
   `redirect`. Don't create content pages without asking.
7. **Verify** — see [Verification](#verification).
8. **Report** — see [What to report](#what-to-report).

The JS module is loaded once per site (`snippet('plug-forms/script')`); check it is there, but
don't add it twice.

## Definition template

```php
'quote-request' => [
    'fields' => [
        'name'    => ['label' => 'form-label-name', 'rules' => ['required'], 'message' => 'error-name'],
        'email'   => ['label' => 'form-label-email', 'rules' => ['required', 'email'], 'message' => 'error-email'],
        'phone'   => ['label' => 'form-label-phone', 'maxLength' => 30],
        'service' => ['label' => 'form-label-service', 'rules' => ['required', 'in' => [['web', 'branding']]], 'message' => 'error-service'],
        'message' => ['label' => 'form-label-message', 'rules' => ['required'], 'maxLength' => 5000, 'message' => 'error-message'],
        'policy'  => ['label' => 'form-label-policy', 'rules' => ['required'], 'message' => 'error-policy'],
    ],
    'email' => [
        // 'to' => '…',   // only with an address the person gave you
        'subject' => 'form-subject-quote',
    ],
    'message'  => 'form-success',
    // 'redirect' => 'offerte/bedankt',
],
```

Rules of thumb:

- `email` fields: `['required', 'email']` (or just `['email']` when optional).
- Free text: always a `maxLength` (5000 for messages, 100–200 for names).
- Selects, radios and checkbox groups: always an `in` rule with the allowed values
  (`'in' => [[...values]]`, note the double brackets).
- Consent checkboxes (privacy policy): `['required']`.
- Labels are used in the notification email: give every field one.
- Field names: lowercase, no spaces; the visitor's address field is called `email` (it is the
  Reply-To by default; otherwise set `'email' => ['replyTo' => '<field>']`).

## Markup template

Copy this pattern; it satisfies the JS module, the plain-post fallback and accessibility.

```php
<?php $form = plugForm('quote-request') ?>
<form <?= $form->attr(['class' => 'quote-form']) ?>>
    <?php if ($form->succeeded()): ?>
        <p class="form-status" data-form-status role="status"><?= esc($form->message()) ?></p>
    <?php else: ?>
        <div class="form-group">
            <label for="quote-name"><?= t('form-label-name') ?></label>
            <input id="quote-name" name="name" type="text" autocomplete="name" maxlength="200"
                   value="<?= $form->old('name') ?>" required <?= $form->aria('name') ?>>
            <p class="error-text" id="<?= $form->errorId('name') ?>" data-error-for="name"><?= esc($form->error('name') ?? '') ?></p>
        </div>

        <div class="form-group">
            <label for="quote-message"><?= t('form-label-message') ?></label>
            <textarea id="quote-message" name="message" maxlength="5000" required <?= $form->aria('message') ?>><?= $form->old('message') ?></textarea>
            <p class="error-text" id="<?= $form->errorId('message') ?>" data-error-for="message"><?= esc($form->error('message') ?? '') ?></p>
        </div>

        <div class="form-group">
            <input id="quote-policy" name="policy" type="checkbox" required <?= $form->checked('policy') ? 'checked' : '' ?> <?= $form->aria('policy') ?>>
            <label for="quote-policy"><?= t('form-label-policy') ?></label>
            <p class="error-text" id="<?= $form->errorId('policy') ?>" data-error-for="policy"><?= esc($form->error('policy') ?? '') ?></p>
        </div>

        <?= $form->hidden() ?>

        <button type="submit" class="btn"><?= t('versturen') ?></button>

        <p class="form-status" data-form-status role="status" <?= $form->failed() ? 'data-type="error"' : '' ?>><?= esc($form->message() ?? '') ?></p>
    <?php endif ?>
</form>
```

Checklist for the markup:

- [ ] `<form <?= $form->attr() ?>>`: never your own `action`, `method` or `id`
      (extra classes via `attr(['class' => …])`).
- [ ] `<?= $form->hidden() ?>` inside the form.
- [ ] Every field: `name` = config key; `value="<?= $form->old('…') ?>"` (or `old()` inside
      `<textarea>`, `checked()` for checkboxes, radios and `<option selected>`);
      `<?= $form->aria('…') ?>`.
- [ ] One error element per field: `id="<?= $form->errorId('…') ?>"` **and**
      `data-error-for="…"`, content `esc($form->error('…') ?? '')`.
- [ ] One status element with `data-form-status` and `role="status"`, **inside the form**
      (so the JS keeps it visible on success), plus the `succeeded()` branch.
- [ ] Every field has a visible `<label for>` or, if the design has none, an `aria-label`.
- [ ] Sensible `type` and `autocomplete` (`email`, `name`, `tel`, `organization`).
- [ ] No email addresses, keys or recipients in the HTML.
- [ ] Unique `id`s (prefix them with the form name); each form used once per page.
- [ ] Links in labels (privacy policy) found with `page('…')?->url()`, null-safe.
- [ ] Every text through `t()`, keys present in every language.

## JavaScript

- Don't write a submit handler. The module handles sending, errors, busy state, success and
  redirects for every `form[data-plug-form]`.
- Custom behaviour goes through the events (`plug-forms:submit`, `plug-forms:success`,
  `plug-forms:error`). Call `event.preventDefault()` on `success` only when you replace the
  default success handling, and then handle `event.detail.data.redirect` yourself.
- Animations (GSAP) respect `prefers-reduced-motion`; analytics calls stay consent-gated
  (`window.gtag?.(…)`).
- Forms injected after page load: call the module's `init()` for them.

## reCAPTCHA

- It is configuration only: two keys in `plug.forms.recaptcha`. Never add Google's script
  tag, a token field or verification code yourself.
- Never invent or copy keys from another project; ask for them. Keys go where the project
  keeps secrets.
- Protected forms need JavaScript; that is intended. Don't build a fallback around it.
- Exempt a form only when asked: `'recaptcha' => false`.
- Tell the person the privacy policy should mention reCAPTCHA.

## Uploads

Read README → File uploads before adding one. Always set `accept` (an explicit, short
extension list), `maxSize` and `maxFiles`; mirror them in the input's `accept` attribute. Files
are attached, not stored: if the brief needs storage, stop and agree on where (it is a
security decision). Check `upload_max_filesize` / `post_max_size` against `maxSize`.

## Custom actions and emails

- Extra behaviour (confirmation email, API call, mailing list) goes in the form's `actions`,
  not in templates or routes.
- A confirmation email to the visitor only when asked; fixed content, never the visitor's
  message echoed back.
- Custom email templates escape everything with `esc()`; don't use the variable names
  `site`, `slot` or `slots` (Kirby 6 reserves them).
- An action that throws turns the response into a 500 after the log and email already
  happened: catch and log errors of non-essential actions (e.g. a newsletter API) yourself.

## Verification

Never report a form as working without having sent it. Use a local setup:

1. **Catch email locally** — start the catcher in the background and add a host config that
   is **not committed** (e.g. `site/config/config.localhost.php`):

   ```bash
   php site/plugins/plug-forms/dev/smtp-sink.php /tmp/plug-forms-mail
   ```

   ```php
   <?php
   return ['email' => ['transport' => ['type' => 'smtp', 'host' => '127.0.0.1', 'port' => 2525, 'security' => false, 'auth' => false]]];
   ```

   If the site's vhost isn't reachable, serve it with `php -S localhost:8000 kirby/router.php`
   (PHP 8.3+ binary) so the host config applies.

2. **Plain posts** (no JS) with `dev/submit.sh`, against a page that really renders the form:

   ```bash
   site/plugins/plug-forms/dev/submit.sh http://localhost:8000/contact contact plain -F email=nope
   site/plugins/plug-forms/dev/submit.sh http://localhost:8000/contact contact json  -F email=test@example.com -F message=Hi -F policy=on
   ```

3. **Check every path**, plain and JSON:

   | Case | Expect |
   |---|---|
   | Empty | 422 / redirect back; a message for every required field |
   | Each invalid value | the right message on the right field |
   | Valid | 200 / 303; one email in the catcher; one line in `site/logs/forms/<form>.jsonl` |
   | Plain post with an error, then reload | values and errors shown once, gone after a second reload |
   | Each language (`/fr/…`) | translated messages; redirect stays in that language |
   | Thank-you page (if any) | `redirect` in JSON, 303 to that page for plain posts |
   | reCAPTCHA keys set | plain post refused with the JavaScript message |

4. **Check the email** in the catcher: `To`, the BCC in the envelope (`RCPT TO` lines),
   `Reply-To` = the visitor, `From` = our address, subject, every field with its label,
   nothing unescaped in the HTML part.

5. **In the browser** with the JS module: errors appear under the right fields, the first
   invalid field gets focus, the button is disabled while sending, success hides the fields
   and shows the message (or redirects), no console errors; check desktop, tablet and phone,
   hover/focus states, and no horizontal overflow.

6. **Clean up**: remove the test lines from the `.jsonl` log (or the file, if it only holds
   tests), the host config, the rate-limit cache (`rm -rf site/cache/*/plug`), and stop the
   catcher and the PHP server.

If you cannot run a browser, say exactly what was not checked visually.

## What to report

- The form name, the route, and the files you changed.
- New translation keys (and which languages still need real copy).
- Recipients, BCC, sender and subject as configured — and anything still a placeholder
  (e.g. `from` before go-live).
- Whether reCAPTCHA is active, and the privacy-policy note if it is.
- What you verified (paths, languages, devices) and what you could not.
- Anything odd you noticed but did not change.

## Common mistakes

| Mistake | Effect |
|---|---|
| Own `action` (`$page->url()`) | Kirby answers with the page (200): JS shows success, nothing is sent |
| Missing `hidden()` | Every submission refused as "expired" |
| `name` differs from the config key | The value is silently ignored |
| Select/radio without an `in` rule | Visitors can send any value |
| Error element without `data-error-for` | JS errors never appear |
| Status element outside the form without `data-form-status="<name>"` | No success message with JS |
| Translation key missing in one language | The key itself is shown as text |
| `from` set to the visitor's address | Mail fails SPF/DMARC and lands in spam |
| Testing with the real recipient | Client receives test mails |
| Same form rendered twice on a page | Duplicate ids, broken JS errors |
| `type="file"` without `accept`/`maxSize` in the config | Default allow-list (pdf, jpg, png, 5 MB) applies, which may not be what the brief needs |

---

# Part 2 — Changing the plugin

## Principles

- **Kirby 6 only, PHP 8.3+, no dependencies.** It must keep working as a plain git submodule
  without Composer. Use Kirby's own tools (`V`, `csrf()`, `Remote`, `Mime`, `F`, the cache,
  `$kirby->email()`) before writing new code.
- **Shared across projects**: keep changes backwards compatible within a major version
  (config keys, helper methods, markup hooks, JSON response shape, log format, API).
  Breaking changes need a new major version and a migration note in the CHANGELOG.
- **Security first**: a new feature never weakens a guard. New input is cleaned and validated
  server-side; new output is escaped; new redirects only go to Kirby pages.
- **Small and boring**: no build step, no framework in `forms.js`, no CSS beyond what a
  feature cannot work without.

## Kirby 6 facts that shaped the code (don't "fix" these)

- **Kirby's language router swallows exceptions** from routes with `language` and renders a
  page instead (a 200 that JS reads as success). `Handler::route()` therefore catches every
  `Throwable` and answers itself. Keep it that way.
- **Language routes receive the `Language` as first argument** in multi-language sites, and
  nothing extra in single-language sites; the routes take `...$args` and use the last one.
- **Sessions don't restore objects** in Kirby 6: flash plain arrays only.
- **Templates get Kirby's globals**: email template variables are `fields`, `submission`,
  `siteTitle` (never `site`, `slot`, `slots`).
- **Unknown field methods throw** in Kirby 6 (Kirby 5 returned the field silently).
- **Plugin options are read with fallbacks** (`option('plug.forms.rateLimit.max', 5)`): a site
  that overrides a nested array (e.g. only the reCAPTCHA keys) loses the plugin's defaults for
  the other keys in it.
- The `hidden` attribute loses against site CSS like `display: grid`; the JS also sets
  `display: none !important`.
- The fill-time signature uses the session's CSRF token as HMAC key: no extra secret needed,
  and it can't be forged without the session.

## Where things live

| Change | File |
|---|---|
| New global option | default in `index.php`, read with a fallback, documented in README |
| New form or field option | `src/Definition.php` (defaults), used where needed, README tables |
| New guard | `src/Guard.php` (`check()` order: cheap checks first, network calls last), a message key in all three translation files, README security table |
| New validation behaviour | `src/Validator.php`, message key in `src/Messages.php` + translations |
| New action | `src/Handler.php::process()` order: log → email → actions → hit → hook |
| Template helper | `src/Form.php`, README helper table, markup contract if it adds a hook |
| JS behaviour | `assets/forms.js` (no dependencies, ES module), README JavaScript section |
| New message | `translations/{nl,fr,en}.php` — all three, real copy, same placeholders |

## Before you commit a plugin change

1. `php -l` on every changed PHP file (PHP 8.3+ binary) and `node --check assets/forms.js`.
2. Run the full verification from Part 1 against a project using the changed plugin
   (symlink the working copy into `site/plugins/plug-forms` for testing, never commit it).
3. Update README (reference) and this file (rules) if behaviour or options changed.
4. Bump the version in `index.php` and `composer.json` (SemVer), add a `CHANGELOG.md` entry.
5. Commit in the plugin repo; projects update their submodule pointer separately.

## Known limits (intended, for now)

- Uploads are attached, not stored.
- Logs are never expired automatically.
- reCAPTCHA v3 only (v2 is being phased out).
- One instance of a form per page.
- The rate limit counts successful submissions only.
