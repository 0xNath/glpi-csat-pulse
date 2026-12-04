# Security & RGPD

## Cryptographic Token Design

- **Stateless HMAC-SHA256**: Tokens are `<base64url(json_payload)>.<base64url(hmac_sha256)>`.
- **Constant-Time Verification**: Signatures are verified strictly using `hash_equals()`.
- **Expiry Enforcement**: Tokens carry `iat` and `exp` claims (default 14 days, configurable 1–90 days). Expired tokens are rejected.
- **Replay & Idempotency**: Each survey carries a 128-bit random `nonce` stored with a `UNIQUE` index on `glpi_plugin_csatpulse_responses.token_nonce`. Administrators can choose between strict single-use replay rejection (`allow_idempotent_update = 0`) or idempotent same-token refinement (`allow_idempotent_update = 1`, default).
- **Score Bounds**: Scores outside `1..5` are rejected at both issuance and verification/recording time.

## Secret Storage

- `survey_token_secret` and `alert_webhook_secret` are registered under `Hooks::SECURED_CONFIGS` so GLPI encrypts them at rest and excludes them from plain config dumps.
- Configuration forms never echo secret values back to the browser.

## Comment Secret & PII Redaction

- Free-text comments are scrubbed by `CommentRedactor` before database persistence or external forwarding.
- Built-in redaction covers private key blocks, JWTs, Bearer tokens, GitHub/OpenAI/AWS/Slack tokens, `password=`/`api_key=` assignments, email addresses, IBANs, phone numbers, and IPv4 addresses.
- When `glpi-documentaliste` is installed, `SecretGuard::redact()` is called fail-open first.

## RGPD Anonymization Mode

- When `anonymize_requesters` is enabled, requester IDs are never stored in cleartext: they are hashed with `hash_hmac('sha256', 'requester:<id>', $anonymize_salt)`.
- Administrators can rotate `anonymize_salt` from `front/config.form.php` and purge legacy identifiers via `Response::purgeRequesterIdentifiers()`.
- Policy changes and anonymization purges are logged to `glpi-siem-bridge` (fail-open) without ever logging secret values or raw PII.

## Strict CSP & GLPI 12 Hardening

- `front/vote.php` sets `Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'`, `X-Content-Type-Options: nosniff`, and `Referrer-Policy: no-referrer`.
- Zero inline `<script>` tags, zero inline `<style>` tags, and zero inline event handlers across all pages.
- All GLPI 12 API changes (`Hooks::CSRF_COMPLIANT` removal, `Session::checkCSRF()` deprecation, `CommonDBTM::$rightname` rules) are guarded cleanly.
