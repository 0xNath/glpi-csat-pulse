# Changelog

All notable changes to `glpi-csat-pulse` are documented in this file.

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
