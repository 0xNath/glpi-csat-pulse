# Changelog

All notable changes to `glpi-csat-pulse` are documented in this file.

## [0.2.0] - 2026-12-04

### Added
- **Multilingual 1-Click Survey Catalog (`SurveyI18n`)**: Full localization of the 1-click micro-survey UI, 1–5 rating labels, quick tags (`fast`, `clear`, `friendly`, `unresolved`, `slow`, `workaround`, `helpful`, `communication`, `recurring`), and thank-you/error copy across 6 languages (`en_GB`, `fr_FR`, `es_ES`, `de_DE`, `pt_BR`, `it_IT`) with `Accept-Language` / GLPI session detection and safe fallback to `en_GB`, wired into `front/vote.php`.
- **Detractor Service-Recovery Workflow Engine (`RecoveryWorkflow`)**: Automatic manager callback task generation on detractor scores (`<= 2` stars) or `urgent_escalation` sentiment (SLA 4h for VIP / 24h standard), strict RGPD anonymization compliance, fail-open `glpi-chatbridge` coaching alert & `glpi-realtime` live push, and lifecycle tracking (`open` -> `contacted` -> `recovered` / `closed`), persisted in `glpi_plugin_csatpulse_recoveries` and wired into `SurveyRecorder`.
- **Executive Monthly CSAT/NPS Board Report & Safe CSV Exporter (`BoardReporter`)**: Structured monthly leadership reports in Markdown, JSON, and CSV (overall CSAT %, NPS score, response rate, top 3 improving vs declining categories, top friction themes, weak-signal summary, and recovery conversion rate) with OWASP CSV formula-injection neutralization (`=`, `+`, `-`, `@`, `\t`, `\r`, `\n`), exposed via `front/report.php` and linked from `front/dashboard.php`.
- **Unit Test Suites**: Added `survey_i18n_test.php`, `recovery_workflow_test.php`, and `board_reporter_test.php`.

## [0.1.0] - 2026-12-04

### Added
- Stateless HMAC-SHA256 1-click micro-survey tokens (`SurveyToken`), vote recorder (`SurveyRecorder`), and strict-CSP mobile-friendly public voting page (`front/vote.php`).
- Comment PII/secret redactor (`CommentRedactor`) with fail-open `glpi-documentaliste` `SecretGuard` delegation and built-in redaction rules.
- Local deterministic FR/EN sentiment & friction-theme classifier (`SentimentClassifier`) and rolling CSAT/NPS/trend/weak-signal engine (`PulseAnalyzer`).
- Cooldown-deduplicated manager alert dispatcher (`AlertDispatcher`) with optional HMAC-signed webhook delivery.
- Fail-open ecosystem bridges (`EcosystemBridge`) for `glpi-realtime`, `glpi-wallboard`, `glpi-chatbridge`, `glpi-siem-bridge`, and `glpi-hive`.
- Native GLPI 11 & 12 Tabler manager dashboard (`front/dashboard.php`) and configuration page (`front/config.form.php`).
- Full GLPI 11 & 12 compatibility guards (`Hooks::CSRF_COMPLIANT`, `Hooks::SECURED_CONFIGS`, `CsrfHelper`, no `$rightname` redeclaration).
- Unit test suite and GitHub Actions CI matrix across PHP 8.2, 8.3, and 8.4.
