# Changelog

## 0.2.0 – 2026-12-18

- Added: the submissions API returns `fields`, the configured field names with their labels in config order (used by plug-panelforms 2.0)
- Fixed: an `in` rule error crashed while building its message; `in` now has its own message (nl, fr, en)
- Added: `AGENT.md` and `CLAUDE.md` with the guideline for building forms and changing the plugin
- Added: extensive README (reference, recipes, security model, troubleshooting, migration from Uniform)
- Added: `dev/smtp-sink.php` and `dev/submit.sh` for local testing

## 0.1.0 – 2026-12-18

First version, replacing Uniform and uniform-recaptcha in Plug projects (Kirby 6).

- Fixed, language-aware route per form: `POST /forms/<name>`
- Plain PHP posts (Post/Redirect/Get) and AJAX submits with the same server logic
- CSRF, honeypot, minimum fill time, origin check, rate limit, reCAPTCHA v3
- Validation with Kirby validators; messages in nl, fr and en
- Notification email with fixed sender, visitor as Reply-To and a global BCC
- JSON Lines log and Panel API for plug-panelforms
- File upload groundwork: validation and email attachments
- Dependency-free JS module with events
