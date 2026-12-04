# CLAUDE.md — glpi-csat-pulse

## Scope
`glpi-csat-pulse` is a native GLPI 11 & 12 plugin (`plugin/`, key `csatpulse`, namespace `GlpiPlugin\Csatpulse`) providing:
1. Stateless HMAC-SHA256 1-click ticket CSAT micro-surveys (`SurveyToken`, `SurveyRecorder`, `front/vote.php`).
2. Local deterministic FR/EN sentiment & friction-theme classification + rolling CSAT/NPS trends and weak-signal detection (`SentimentClassifier`, `PulseAnalyzer`).
3. Live manager alerts with cooldown deduplication & fail-open ecosystem bridges (`AlertDispatcher`, `EcosystemBridge`).
4. Native GLPI Tabler UI (`front/dashboard.php`, `front/vote.php`, `front/config.form.php`) under strict CSP.

## Hard Runtime & Security Rules
- **GLPI 12 compatibility**:
  - Always guard `Hooks::CSRF_COMPLIANT` with `if (defined(Hooks::class . '::CSRF_COMPLIANT'))`.
  - Never redeclare `static $rightname` on `CommonDBTM` subclasses; override `canView()` / `canCreate()`.
  - Use `CsrfHelper` instead of calling deprecated `Session::checkCSRF()` / `Session::getNewCSRFToken()` directly.
  - Keep `plugin_init_csatpulse()` fail-open (`try { ... } catch (\Throwable)`).
- **Security & RGPD**:
  - Register `survey_token_secret` and `alert_webhook_secret` in `Hooks::SECURED_CONFIGS`.
  - Use `hash_equals()` for HMAC verification.
  - Scrub comments with `CommentRedactor` (fail-open `glpi-documentaliste` `SecretGuard` + built-in redactor) before storage, AI, or notifications.
  - Never emit raw requester PII or secrets to webhooks, `glpi-realtime`, `glpi-chatbridge`, `glpi-siem-bridge`, or `glpi-hive`.
- **UI & CSP**:
  - Native Tabler/Bootstrap classes (`--tblr-*`, `card`, `btn`, `badge`, `table`, `ti ti-*`).
  - Zero inline `<script>`, zero inline `<style>`, zero `onclick=`/`onchange=` attributes.

## Verification
Run locally before committing:
```bash
find plugin -name '*.php' -print0 | xargs -0 -n1 php -l
node --check plugin/public/js/csatpulse.js
for t in plugin/tests/*_test.php; do php "$t"; done
```
